<?php

namespace App\Mail\Auth;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WelcomeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly User $user,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Willkommen bei Questify',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.auth.welcome',
            with: [
                'name' => $this->user->real_name,
                'appUrl' => config('app.url'),
                'supportEmail' => config('mail.support.address'),
            ],
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
