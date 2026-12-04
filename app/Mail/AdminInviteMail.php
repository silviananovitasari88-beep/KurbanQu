<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdminInviteMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $inviteUrl,
        public readonly string $email,
        public readonly string $expiresAt
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: '[KurbanQu] Undangan Registrasi Admin Panitia Kurban'
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.admin-invite'
        );
    }
}
