<?php

namespace App\Mail\Auth;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class LoginAlertMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly User $user,
        public readonly string $provider,
        public readonly string $deviceName,
        public readonly ?string $ipAddress,
        public readonly ?string $userAgent,
        public readonly string $loggedInAt,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Neuer Login bei Questify',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.auth.login-alert',
            with: [
                'name' => $this->user->real_name,
                'provider' => $this->provider,
                'deviceName' => $this->deviceName,
                'ipAddress' => $this->ipAddress,
                'userAgent' => $this->userAgent,
                'loggedInAt' => $this->loggedInAt,
                'supportEmail' => config('mail.support.address'),
            ],
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
