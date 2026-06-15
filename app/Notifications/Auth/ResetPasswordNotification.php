<?php

namespace App\Notifications\Auth;

use Illuminate\Auth\Notifications\ResetPassword as BaseResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class ResetPasswordNotification extends BaseResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $url = $this->resetUrl($notifiable);

        return (new MailMessage)
            ->subject('Questify Passwort zurücksetzen')
            ->markdown('emails.auth.password-reset', [
                'name' => $notifiable->real_name,
                'resetUrl' => $url,
                'expireMinutes' => config('auth.passwords.'.config('auth.defaults.passwords').'.expire'),
                'supportEmail' => config('mail.support.address'),
            ]);
    }
}
