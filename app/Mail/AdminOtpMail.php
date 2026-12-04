<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdminOtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $otpCode,
        public readonly string $email,
        public readonly string $expiresAt
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: '[KurbanQu] Kode Verifikasi OTP Registrasi Admin'
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.admin-otp'
        );
    }
}
