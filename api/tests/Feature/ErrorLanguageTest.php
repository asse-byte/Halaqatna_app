<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * NFR6 — an Arabic screen gets the API's error messages in Arabic.
 *
 * The clients send `X-Locale`; without it the API keeps its English messages, which is what
 * every other test in this suite asserts.
 */
class ErrorLanguageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedWorld();
    }

    public function test_a_failed_sign_in_is_answered_in_the_language_asked_for(): void
    {
        $bad = ['email' => 't1@x.sa', 'password' => 'wrong-password'];

        $this->withHeader('X-Locale', 'ar')->postJson('/api/auth/login', $bad)
            ->assertStatus(401)->assertJsonPath('message', 'البريد الإلكتروني أو كلمة المرور غير صحيحة.');
        $this->flushHeaders()->postJson('/api/auth/login', $bad)
            ->assertStatus(401)->assertJsonPath('message', 'Invalid credentials');
        $this->withHeader('X-Locale', 'en')->postJson('/api/auth/login', $bad)
            ->assertStatus(401)->assertJsonPath('message', 'Invalid credentials');
    }

    public function test_validation_errors_name_the_field_in_arabic(): void
    {
        $this->withHeader('X-Locale', 'ar')->postJson('/api/auth/login', ['email' => 'not-an-email'])
            ->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'يجب أن يكون البريد الإلكتروني عنوان بريد إلكتروني صحيحًا.')
            ->assertJsonPath('errors.password.0', 'حقل كلمة المرور مطلوب.');
    }

    public function test_a_refused_action_and_a_missing_session_are_in_arabic(): void
    {
        $this->withHeader('X-Locale', 'ar')->getJson('/api/students')
            ->assertStatus(401)->assertJsonPath('message', 'يجب تسجيل الدخول أولًا.');

        // t1 is not assigned to s2 (TestCase::seedWorld).
        $this->as($this->token('t1@x.sa'))->withHeader('X-Locale', 'ar')->postJson('/api/sessions', [
            'student_id' => $this->s2->student_id, 'session_date' => now()->toDateString(),
            'attendance_status' => 'P', 'pages_memorized' => 1,
        ])->assertStatus(403)->assertJsonPath('message', 'هذا الطالب غير مُسنَد إليك.');
    }

    public function test_a_message_with_a_number_keeps_the_number_and_the_arabic_surah_name(): void
    {
        $token = $this->token('t1@x.sa');
        $this->as($token)->withHeader('X-Locale', 'ar')->postJson('/api/sessions', [
            'student_id' => $this->s1->student_id, 'session_date' => now()->toDateString(),
            'attendance_status' => 'P', 'pages_memorized' => 1,
            'surah_from' => 1, 'ayah_from' => 9, 'surah_to' => 1, 'ayah_to' => 9,
        ])->assertStatus(422)->assertJsonPath('message', 'سورة الفاتحة عدد آياتها 7 فقط.');

        $this->as($token)->postJson('/api/sessions', [
            'student_id' => $this->s1->student_id, 'session_date' => now()->toDateString(),
            'attendance_status' => 'P', 'pages_memorized' => 1,
            'surah_from' => 1, 'ayah_from' => 9, 'surah_to' => 1, 'ayah_to' => 9,
        ])->assertStatus(422)->assertJsonPath('message', 'Surah Al-Fatihah has only 7 ayahs.');
    }

    /** A translation may drop a placeholder (the role code), never invent one. */
    public function test_every_arabic_message_uses_only_placeholders_its_english_text_has(): void
    {
        $lines = json_decode(file_get_contents(lang_path('ar.json')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertNotEmpty($lines);
        foreach ($lines as $en => $ar) {
            preg_match_all('/:([a-z_]+)/', $en, $want);
            preg_match_all('/:([a-z_]+)/', $ar, $got);
            $this->assertSame([], array_diff($got[1], $want[1]), "unknown placeholder in the Arabic for \"{$en}\"");
        }
    }
}
