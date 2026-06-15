<?php

namespace App\Mail\Auth;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PasswordChangedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly User $user,
        public readonly string $changedAt,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Dein Questify-Passwort wurde geändert',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.auth.password-changed',
            with: [
                'name' => $this->user->real_name,
                'changedAt' => $this->changedAt,
                'supportEmail' => config('mail.support.address'),
            ],
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
