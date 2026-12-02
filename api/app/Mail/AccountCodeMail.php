<?php

namespace App\Mail;

use App\Models\StaffEmailCode;
use App\Models\StaffUser;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * FR1a — the e-mail that carries a one-time code, in the account holder's own language.
 * It says what the code is for, how long it lasts, and what to do if it was not expected.
 */
class AccountCodeMail extends Mailable
{
    private const TEXT = [
        'ar' => [
            StaffEmailCode::VERIFY_EMAIL => [
                'subject' => 'رمز تأكيد بريدك الإلكتروني في حلقتنا',
                'intro' => 'طلبت تأكيد هذا البريد لحسابك في حلقتنا. أدخل هذا الرمز في صفحة «حسابي»:',
                'ignore' => 'إن لم تطلب هذا فتجاهل الرسالة، ولن يتغير شيء في حسابك.',
            ],
            StaffEmailCode::RESET_PASSWORD => [
                'subject' => 'رمز استعادة كلمة المرور في حلقتنا',
                'intro' => 'طلبت تعيين كلمة مرور جديدة لحسابك في حلقتنا. أدخل هذا الرمز في صفحة الدخول:',
                'ignore' => 'إن لم تطلب هذا فتجاهل الرسالة، فكلمة مرورك لم تتغير.',
            ],
            'greeting' => 'السلام عليكم :name،',
            'expires' => 'ينتهي الرمز بعد :minutes دقيقة، ويُستعمل مرة واحدة فقط. لا تشاركه مع أحد.',
            'signature' => 'فريق حلقتنا',
        ],
        'en' => [
            StaffEmailCode::VERIFY_EMAIL => [
                'subject' => 'Your Halaqtna e-mail confirmation code',
                'intro' => 'You asked to confirm this address for your Halaqtna account. Enter this code on the My account page:',
                'ignore' => 'If you did not ask for this, ignore this message. Nothing on your account changes.',
            ],
            StaffEmailCode::RESET_PASSWORD => [
                'subject' => 'Your Halaqtna password reset code',
                'intro' => 'You asked to set a new password for your Halaqtna account. Enter this code on the sign-in page:',
                'ignore' => 'If you did not ask for this, ignore this message. Your password has not changed.',
            ],
            'greeting' => 'Hello :name,',
            'expires' => 'The code expires in :minutes minutes and works once. Do not share it with anyone.',
            'signature' => 'The Halaqtna team',
        ],
    ];

    public function __construct(public StaffUser $user, public string $purpose, public string $code, public int $minutes) {}

    /** The account's language, falling back to Arabic, the deployment's default. */
    public function lines(): array
    {
        $t = self::TEXT[$this->user->locale] ?? self::TEXT['ar'];

        return [
            'rtl' => ($this->user->locale ?? 'ar') !== 'en',
            'subject' => $t[$this->purpose]['subject'],
            'greeting' => str_replace(':name', $this->user->name, $t['greeting']),
            'intro' => $t[$this->purpose]['intro'],
            'expires' => str_replace(':minutes', (string) $this->minutes, $t['expires']),
            'ignore' => $t[$this->purpose]['ignore'],
            'signature' => $t['signature'],
        ];
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->lines()['subject']);
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.account-code',
            text: 'mail.account-code-text',
            with: $this->lines() + ['code' => $this->code],
        );
    }
}
