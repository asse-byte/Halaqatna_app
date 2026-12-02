<?php

namespace App\Http\Controllers;

use App\Models\StaffEmailCode;
use App\Models\StaffUser;
use App\Services\AuditLogger;
use App\Services\AuthRbacService;
use App\Services\EmailCodeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * FR1a — e-mail verification and password recovery for staff accounts.
 *
 * Two steps, in this order:
 *
 *  1. Verification (signed in, My account). The address on an account is only known to be
 *     well-formed until its holder types back a code sent to it. Then email_verified_at is set.
 *  2. Recovery (signed out, sign-in page). A reset code is sent ONLY to a verified address,
 *     and only the address already stored on the account: the request names an account, it
 *     does not choose where the mail goes. With the code the holder sets a new password,
 *     which also signs every device out (the tokens carry the old hash's fingerprint).
 *
 * Students have no e-mail and no password (§2.4); their access code is re-issued by their
 * teacher (FR3), so none of this applies to them.
 */
class AccountRecoveryController extends Controller
{
    /** Codes one account may be sent per purpose in an hour: 5 codes × 5 guesses each. */
    private const CODES_PER_HOUR = 5;

    /** Reset requests and wrong reset codes one IP may make before a pause (NFR3a). */
    private const IP_MAX = 10;

    private const IP_DECAY_SECONDS = 15 * 60;

    /** Same answer for every reset request, so it never says whether an address has an account (§5.1). */
    private const REQUEST_ACCEPTED = 'If this e-mail is the confirmed address of a Halaqtna account, a code has been sent to it.';

    private const BAD_CODE = 'The code is not correct or has expired. Request a new one.';

    public function __construct(AuthRbacService $rbac, AuditLogger $audit, private EmailCodeService $codes)
    {
        parent::__construct($rbac, $audit);
    }

    // ---------- 1. Verification, signed in ----------

    /** Sends a confirmation code to the address on the caller's own account. */
    public function sendVerification(Request $r)
    {
        $a = $this->actor($r);
        $this->rbac->requireRole($a, ['SYS_ADMIN', 'CIRCLE_ADMIN', 'TEACHER']);
        $u = $a['model'];
        abort_if($u->email_verified_at !== null, 409, 'This e-mail address is already confirmed');
        $this->codes->requireDelivery();
        $this->throttleCodes($u, StaffEmailCode::VERIFY_EMAIL);

        abort_unless($this->codes->send($u, StaffEmailCode::VERIFY_EMAIL), 502, 'The e-mail could not be sent. Check that the address is correct, or try again later.');

        return response()->json(['sent' => true, 'email' => $u->email, 'expires_in_minutes' => EmailCodeService::CODE_TTL_MINUTES]);
    }

    /** The holder types the code back: the address is now known to reach them. */
    public function verify(Request $r)
    {
        $a = $this->actor($r);
        $this->rbac->requireRole($a, ['SYS_ADMIN', 'CIRCLE_ADMIN', 'TEACHER']);
        $d = $r->validate(['code' => 'required|string|max:12']);
        $u = $a['model'];
        abort_if($u->email_verified_at !== null, 409, 'This e-mail address is already confirmed');
        abort_unless($this->codes->check($u, StaffEmailCode::VERIFY_EMAIL, $d['code']), 422, self::BAD_CODE);

        $u->email_verified_at = now();
        $u->save();
        $this->audit->log($a, 'UPDATE', 'staff_user', $u->user_id, ['event' => 'email_verified', 'email' => $u->email]);

        return response()->json($u->toPublic());
    }

    // ---------- 2. Recovery, signed out ----------

    /**
     * Step one of a reset. Always the same 200 and the same message, and never faster than
     * the configured floor, whether the address is unknown, unverified, suspended or real —
     * the answer and its timing must not reveal which (§5.1).
     */
    public function forgot(Request $r)
    {
        $this->codes->requireDelivery();
        $this->lowercaseEmail($r);
        $d = $r->validate(['email' => 'required|email|max:160']);
        $ipKey = 'pwreset:request:'.$r->ip();
        $this->guardIp($ipKey);
        RateLimiter::hit($ipKey, self::IP_DECAY_SECONDS);

        $started = microtime(true);
        $u = StaffUser::where('email', $d['email'])->first();
        if ($u && $u->is_active && $u->email_verified_at !== null && $this->canSend($u, StaffEmailCode::RESET_PASSWORD)) {
            RateLimiter::hit($this->codeKey($u, StaffEmailCode::RESET_PASSWORD), 3600);
            if ($this->codes->send($u, StaffEmailCode::RESET_PASSWORD)) {
                $this->audit->anonymous('CREATE', 'password_reset_code', $u->user_id, ['ip' => $r->ip()]);
            }
        }
        $this->padTo($started);

        return response()->json(['message' => __(self::REQUEST_ACCEPTED), 'expires_in_minutes' => EmailCodeService::CODE_TTL_MINUTES]);
    }

    /** Step two: the code from the e-mail, and the new password. */
    public function reset(Request $r)
    {
        $this->lowercaseEmail($r);
        $d = $r->validate([
            'email' => 'required|email|max:160',
            'code' => 'required|string|max:12',
            'password' => 'required|'.self::PASSWORD_RULE.'|confirmed',
        ]);
        $ipKey = 'pwreset:verify:'.$r->ip();
        $this->guardIp($ipKey);

        $u = StaffUser::with('role')->where('email', $d['email'])->first();
        $ok = $u && $u->is_active && $this->codes->check($u, StaffEmailCode::RESET_PASSWORD, $d['code']);
        if (! $ok) {
            RateLimiter::hit($ipKey, self::IP_DECAY_SECONDS);
            throw new HttpException(422, self::BAD_CODE);
        }

        // A new hash also signs out every device still holding a token for the old one.
        $u->password_hash = Hash::make($d['password']);
        $u->save();
        RateLimiter::clear('login:staff:'.$r->ip().':'.$u->email);
        // The holder is the actor; the payload says how they got in. No password is recorded.
        $this->audit->log(['type' => 'staff', 'id' => $u->user_id], 'UPDATE', 'staff_user', $u->user_id, ['event' => 'password_reset_by_email', 'ip' => $r->ip()]);

        return response()->json(['reset' => true]);
    }

    // ---------- limits ----------

    private function codeKey(StaffUser $u, string $purpose): string
    {
        return 'email-code:'.$purpose.':'.$u->user_id;
    }

    /** A new code only after the cooldown, and no more than CODES_PER_HOUR an hour. */
    private function canSend(StaffUser $u, string $purpose): bool
    {
        return $this->codes->cooldownRemaining($u, $purpose) === 0
            && ! RateLimiter::tooManyAttempts($this->codeKey($u, $purpose), self::CODES_PER_HOUR);
    }

    /** The signed-in path may say why no code was sent: the caller already owns the account. */
    private function throttleCodes(StaffUser $u, string $purpose): void
    {
        $wait = $this->codes->cooldownRemaining($u, $purpose);
        if ($wait === 0 && RateLimiter::tooManyAttempts($this->codeKey($u, $purpose), self::CODES_PER_HOUR)) {
            $wait = RateLimiter::availableIn($this->codeKey($u, $purpose));
        }
        if ($wait > 0) {
            throw new HttpException(429, __('Please wait :seconds seconds before asking for another code.', ['seconds' => $wait]), null, ['Retry-After' => (string) $wait]);
        }
        RateLimiter::hit($this->codeKey($u, $purpose), 3600);
    }

    private function guardIp(string $key): void
    {
        if (RateLimiter::tooManyAttempts($key, self::IP_MAX)) {
            $seconds = RateLimiter::availableIn($key);
            throw new HttpException(429, __('Too many attempts. Try again in :minutes minute(s).', ['minutes' => max(1, (int) ceil($seconds / 60))]), null, ['Retry-After' => (string) $seconds]);
        }
    }

    /** Sleeps until the request has taken at least the configured floor (0 in the tests). */
    private function padTo(float $started): void
    {
        $remaining = (int) config('halaqtna.recovery_response_floor_ms', 0) - (int) ((microtime(true) - $started) * 1000);
        if ($remaining > 0) {
            usleep($remaining * 1000);
        }
    }
}
