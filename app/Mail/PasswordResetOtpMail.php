<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class PasswordResetOtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly string $code) {}

    public function build(): static
    {
        $html = '<p>Gunakan kode berikut untuk mengatur ulang password akun Anda:</p>'
            .'<p style="font-size: 24px; font-weight: bold; letter-spacing: 4px;">'
            .e($this->code)
            .'</p>'
            .'<p>Kode ini berlaku selama 10 menit. Jika Anda tidak meminta pengaturan ulang password, abaikan email ini.</p>';

        return $this
            ->subject('Kode OTP Reset Password')
            ->html($html);
    }
}
