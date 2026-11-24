<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;

class OtpMail extends Mailable
{
    public function __construct(
        public readonly User $user,
        public readonly string $code,
        public readonly string $purpose,
    ) {}

    public function build(): static
    {
        $fromAddress = config('mail.from.address') ?: 'no-reply@localhost';
        $fromName = config('mail.from.name') ?: config('app.name');

        return $this->from($fromAddress, $fromName)
            ->view('emails.otp')
            ->subject('Kode verifikasi '.config('app.name'));
    }
}
