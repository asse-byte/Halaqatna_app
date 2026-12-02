<?php

namespace Tests\Feature;

use App\Mail\AccountCodeMail;
use App\Models\AuditLog;
use App\Models\StaffEmailCode;
use App\Models\StaffUser;
use App\Services\EmailCodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * FR1a — e-mail verification, then password recovery through the verified address only.
 */
class AccountRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private const NEW_PASSWORD = 'NewPass#2027';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedWorld();
        Cache::flush();
        Mail::fake();
    }

    /** The code in the last e-mail sent to this address, read the way the holder would. */
    private function lastCode(string $email): string
    {
        $code = null;
        Mail::assertSent(AccountCodeMail::class, function (AccountCodeMail $m) use ($email, &$code) {
            if ($m->hasTo($email)) {
                $code = $m->code;
            }

            return true;
        });
        $this->assertNotNull($code, "no code was sent to {$email}");

        return $code;
    }

    private function wrong(string $code): string
    {
        return str_pad((string) (((int) $code + 1) % 1000000), 6, '0', STR_PAD_LEFT);
    }

    private function verify(StaffUser $u): void
    {
        $token = $this->token($u->email);
        $this->as($token)->postJson('/api/me/email/send-code')->assertOk();
        $this->as($token)->postJson('/api/me/email/verify', ['code' => $this->lastCode($u->email)])->assertOk();
        Mail::fake(); // start the next part of the test with an empty outbox
        Cache::flush();
    }

    private function forgot(string $email)
    {
        return $this->asGuest()->postJson('/api/auth/password/forgot', ['email' => $email]);
    }

    private function reset(string $email, string $code, string $password = self::NEW_PASSWORD)
    {
        return $this->asGuest()->postJson('/api/auth/password/reset', [
            'email' => $email, 'code' => $code, 'password' => $password, 'password_confirmation' => $password,
        ]);
    }

    // ---------- verification ----------

    public function test_a_new_account_starts_with_an_unconfirmed_email(): void
    {
        $this->as($this->token('t1@x.sa'))->getJson('/api/auth/me')->assertOk()->assertJsonPath('user.email_verified', false);
    }

    public function test_the_holder_confirms_their_email_with_the_code_sent_to_it(): void
    {
        $token = $this->token('t1@x.sa');
        $this->as($token)->postJson('/api/me/email/send-code')->assertOk()->assertJsonPath('email', 't1@x.sa');
        $code = $this->lastCode('t1@x.sa');
        Mail::assertSent(AccountCodeMail::class, 1);

        $this->as($token)->postJson('/api/me/email/verify', ['code' => $this->wrong($code)])->assertStatus(422);
        $this->assertNull($this->t1->fresh()->email_verified_at);

        $this->as($token)->postJson('/api/me/email/verify', ['code' => $code])->assertOk()->assertJsonPath('email_verified', true);
        $this->assertNotNull($this->t1->fresh()->email_verified_at);
        $this->assertTrue(AuditLog::where('entity', 'staff_user')->where('entity_id', $this->t1->user_id)
            ->get()->contains(fn ($row) => ($row->payload_json['event'] ?? null) === 'email_verified'));

        // Confirmed once: asking again is refused, and the used code is gone.
        $this->as($token)->postJson('/api/me/email/send-code')->assertStatus(409);
        $this->assertDatabaseCount('staff_email_code', 0);
    }

    public function test_only_a_hash_of_the_code_is_stored(): void
    {
        $this->as($this->token('t1@x.sa'))->postJson('/api/me/email/send-code')->assertOk();
        $code = $this->lastCode('t1@x.sa');
        $row = StaffEmailCode::firstOrFail();

        $this->assertNotSame($code, $row->code_hash);
        $this->assertStringStartsWith('$2y$', $row->code_hash);
        $this->assertSame(6, strlen($code));
    }

    public function test_a_second_code_within_the_cooldown_is_refused(): void
    {
        $token = $this->token('t1@x.sa');
        $this->as($token)->postJson('/api/me/email/send-code')->assertOk();
        $this->as($token)->postJson('/api/me/email/send-code')->assertStatus(429)->assertHeader('Retry-After');

        $this->travel(EmailCodeService::RESEND_COOLDOWN_SECONDS + 1)->seconds();
        $this->as($token)->postJson('/api/me/email/send-code')->assertOk();
    }

    public function test_changing_the_email_makes_it_unconfirmed_again_and_voids_a_pending_code(): void
    {
        $this->verify($this->t1);
        $this->assertNotNull($this->t1->fresh()->email_verified_at);

        // The holder changes it themself.
        $token = $this->token('t1@x.sa');
        $this->as($token)->patchJson('/api/me/profile', ['email' => 'teacher.one@x.sa'])->assertOk()->assertJsonPath('email_verified', false);

        // A code requested for the new address, then the supervisor changes the address again.
        $token = $this->token('teacher.one@x.sa');
        $this->as($token)->postJson('/api/me/email/send-code')->assertOk();
        $code = $this->lastCode('teacher.one@x.sa');
        $this->as($this->token('a1@x.sa'))->patchJson("/api/staff/{$this->t1->user_id}", ['email' => 'teacher.uno@x.sa'])->assertOk();

        $this->assertNull($this->t1->fresh()->email_verified_at);
        $this->assertDatabaseCount('staff_email_code', 0);
        $this->as($this->token('teacher.uno@x.sa'))->postJson('/api/me/email/verify', ['code' => $code])->assertStatus(422);
    }

    public function test_saving_other_details_keeps_the_email_confirmed(): void
    {
        $this->verify($this->t1);
        $this->as($this->token('t1@x.sa'))->patchJson('/api/me/profile', ['email' => 't1@x.sa', 'phone' => '+966500000000'])
            ->assertOk()->assertJsonPath('email_verified', true);
    }

    // ---------- recovery ----------

    public function test_a_reset_code_goes_only_to_a_confirmed_address(): void
    {
        $body = $this->forgot('t1@x.sa')->assertOk()->json('message');
        Mail::assertNothingSent();

        // An unknown address gets exactly the same answer.
        $this->assertSame($body, $this->forgot('nobody@x.sa')->assertOk()->json('message'));
        Mail::assertNothingSent();

        $this->verify($this->t1);
        $this->assertSame($body, $this->forgot('T1@x.sa')->assertOk()->json('message'));
        Mail::assertSent(AccountCodeMail::class, fn (AccountCodeMail $m) => $m->hasTo('t1@x.sa') && $m->purpose === StaffEmailCode::RESET_PASSWORD);
    }

    public function test_the_code_sets_a_new_password_and_signs_out_other_devices(): void
    {
        $this->verify($this->t1);
        $oldToken = $this->token('t1@x.sa');
        $this->forgot('t1@x.sa')->assertOk();
        $code = $this->lastCode('t1@x.sa');

        $this->reset('t1@x.sa', $this->wrong($code))->assertStatus(422);
        $this->reset('t1@x.sa', $code)->assertOk()->assertJsonPath('reset', true);

        $this->as($oldToken)->getJson('/api/auth/me')->assertStatus(401);
        $this->asGuest()->postJson('/api/auth/login', ['email' => 't1@x.sa', 'password' => self::PASSWORD])->assertStatus(401);
        $this->asGuest()->postJson('/api/auth/login', ['email' => 't1@x.sa', 'password' => self::NEW_PASSWORD])->assertOk();

        // Used once, never again.
        $this->reset('t1@x.sa', $code, 'Another#2027')->assertStatus(422);
        $this->assertTrue(AuditLog::where('actor_user_id', $this->t1->user_id)
            ->get()->contains(fn ($row) => ($row->payload_json['event'] ?? null) === 'password_reset_by_email'));
        $this->assertStringNotContainsString(self::NEW_PASSWORD, AuditLog::all()->toJson());
    }

    public function test_a_code_for_one_account_does_not_reset_another(): void
    {
        $this->verify($this->t1);
        $this->verify($this->t2);
        $this->forgot('t1@x.sa')->assertOk();
        $code = $this->lastCode('t1@x.sa');

        $this->reset('t2@x.sa', $code)->assertStatus(422);
        $this->reset('t1@x.sa', $code)->assertOk();
    }

    public function test_five_wrong_codes_void_the_code(): void
    {
        $this->verify($this->t1);
        $this->forgot('t1@x.sa')->assertOk();
        $code = $this->lastCode('t1@x.sa');

        for ($i = 0; $i < EmailCodeService::MAX_CODE_ATTEMPTS; $i++) {
            $this->reset('t1@x.sa', $this->wrong($code))->assertStatus(422);
        }
        $this->reset('t1@x.sa', $code)->assertStatus(422);
    }

    public function test_an_expired_code_is_refused(): void
    {
        $this->verify($this->t1);
        $this->forgot('t1@x.sa')->assertOk();
        $code = $this->lastCode('t1@x.sa');

        $this->travel(EmailCodeService::CODE_TTL_MINUTES + 1)->minutes();
        $this->reset('t1@x.sa', $code)->assertStatus(422);
    }

    public function test_a_suspended_account_is_sent_nothing(): void
    {
        $this->verify($this->t1);
        $this->t1->forceFill(['is_active' => false])->save();
        $this->forgot('t1@x.sa')->assertOk();
        Mail::assertNothingSent();
    }

    public function test_wrong_codes_from_one_ip_are_throttled(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->reset('t1@x.sa', '123456')->assertStatus(422);
        }
        $this->reset('t1@x.sa', '123456')->assertStatus(429)->assertHeader('Retry-After');
    }

    public function test_a_production_server_without_a_real_mailer_says_so(): void
    {
        $this->app['env'] = 'production';
        config(['mail.default' => 'log']);

        $this->forgot('t1@x.sa')->assertStatus(503);
        $this->as($this->token('t1@x.sa'))->postJson('/api/me/email/send-code')->assertStatus(503);
    }

    public function test_the_email_is_written_in_the_holders_language(): void
    {
        $this->t1->forceFill(['locale' => 'en'])->save();
        $this->as($this->token('t1@x.sa'))->postJson('/api/me/email/send-code')->assertOk();
        Mail::assertSent(AccountCodeMail::class, fn (AccountCodeMail $m) => $m->envelope()->subject === 'Your Halaqtna e-mail confirmation code');

        $html = (new AccountCodeMail($this->t2, StaffEmailCode::RESET_PASSWORD, '042137', 15))->render();
        $this->assertStringContainsString('042137', $html);
        $this->assertStringContainsString('dir="rtl"', $html);
    }
}
