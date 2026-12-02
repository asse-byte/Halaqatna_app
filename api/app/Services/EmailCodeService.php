<?php

namespace App\Services;

use App\Mail\AccountCodeMail;
use App\Models\StaffEmailCode;
use App\Models\StaffUser;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * FR1a — one-time codes sent by e-mail: the proof that a staff member reads the inbox on
 * their account, and the way back in when they forget their password.
 *
 * The method, in the order a code lives through it:
 *
 *  1. Generation — six decimal digits drawn with random_int(), PHP's cryptographically
 *     secure generator (CSPRNG). Six digits are easy to type from a phone; the code's
 *     strength comes from the limits below, not from its length.
 *  2. Storage — only Hash::make($code) is kept (bcrypt, as for passwords, NFR3), with the
 *     address it was sent to and an expiry CODE_TTL_MINUTES ahead. One live code per
 *     account and purpose: a new request replaces the old row, so only the latest e-mail works.
 *  3. Delivery — to the address on the account and to no other. The caller never names the
 *     address a code goes to: a reset request is matched against stored accounts and, if it
 *     matches a verified one, the code goes to that stored address.
 *  4. Checking — a code is accepted once, before it expires, for the address it was sent to,
 *     and only within MAX_CODE_ATTEMPTS wrong guesses. The fifth wrong guess deletes it.
 *     A million possible codes against five guesses is a 1 in 200,000 chance per code.
 */
class EmailCodeService
{
    public const CODE_TTL_MINUTES = 15;

    public const MAX_CODE_ATTEMPTS = 5;

    /** A new code for the same account and purpose is refused within this window. */
    public const RESEND_COOLDOWN_SECONDS = 60;

    /**
     * Whether this server can actually deliver mail. The `log` and `array` mailers accept a
     * message and deliver nothing; on a production server that would tell a teacher "code
     * sent" while nothing ever arrives, so the endpoints refuse with a clear 503 instead.
     * Development and the tests use those mailers on purpose and are let through.
     */
    public function canDeliver(): bool
    {
        return ! (app()->isProduction() && in_array(config('mail.default'), ['log', 'array'], true));
    }

    public function requireDelivery(): void
    {
        if (! $this->canDeliver()) {
            throw new HttpException(503, 'E-mail is not set up on this server yet. Ask the Halaqtna team.');
        }
    }

    /** Seconds before another code may be sent for this account and purpose, or 0. */
    public function cooldownRemaining(StaffUser $user, string $purpose): int
    {
        $last = StaffEmailCode::where('user_id', $user->user_id)->where('purpose', $purpose)->first();
        if (! $last) {
            return 0;
        }
        $elapsed = now()->getTimestamp() - $last->created_at->getTimestamp();

        return max(0, self::RESEND_COOLDOWN_SECONDS - $elapsed);
    }

    /**
     * Issues a code for the account's CURRENT address and e-mails it there.
     * Returns false when the mail server refused the message; the code is withdrawn then,
     * so a code nobody received cannot be guessed at.
     */
    public function send(StaffUser $user, string $purpose): bool
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        StaffEmailCode::updateOrCreate(
            ['user_id' => $user->user_id, 'purpose' => $purpose],
            [
                'email' => $user->email,
                'code_hash' => Hash::make($code),
                'attempts' => 0,
                'expires_at' => now()->addMinutes(self::CODE_TTL_MINUTES),
                'created_at' => now(),
            ],
        );

        try {
            Mail::to($user->email)->send(new AccountCodeMail($user, $purpose, $code, self::CODE_TTL_MINUTES));

            return true;
        } catch (\Throwable $e) {
            // The address and the error go to the server log, never the code.
            Log::error('FR1a: could not send an account e-mail', ['user_id' => $user->user_id, 'purpose' => $purpose, 'error' => $e->getMessage()]);
            StaffEmailCode::where('user_id', $user->user_id)->where('purpose', $purpose)->delete();

            return false;
        }
    }

    /**
     * True exactly once for a right code. A wrong code counts an attempt; the last allowed
     * wrong attempt, an expired code and a code sent to an address the account no longer
     * has all delete the row, so every later try fails as well.
     */
    public function check(StaffUser $user, string $purpose, string $code): bool
    {
        $row = StaffEmailCode::where('user_id', $user->user_id)->where('purpose', $purpose)->first();
        if (! $row) {
            Hash::check($code, $this->dummyHash()); // same cost whether or not a code exists

            return false;
        }
        if ($row->expires_at->isPast() || $row->email !== $user->email) {
            $row->delete();

            return false;
        }
        if (! Hash::check(preg_replace('/\D/', '', $code), $row->code_hash)) {
            $row->attempts + 1 >= self::MAX_CODE_ATTEMPTS ? $row->delete() : $row->increment('attempts');

            return false;
        }
        $row->delete();

        return true;
    }

    private function dummyHash(): string
    {
        static $hash;

        return $hash ??= Hash::make('000000');
    }
}
