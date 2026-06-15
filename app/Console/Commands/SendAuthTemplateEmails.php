<?php

namespace App\Console\Commands;

use App\Mail\Auth\LoginAlertMail;
use App\Mail\Auth\PasswordChangedMail;
use App\Mail\Auth\WelcomeMail;
use App\Models\User;
use App\Notifications\Auth\ResetPasswordNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class SendAuthTemplateEmails extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mail:test-auth-templates {email : Zieladresse für alle Auth-E-Mails}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sendet alle Auth-E-Mail-Templates an eine Zieladresse';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $email = (string) $this->argument('email');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Ungültige E-Mail-Adresse.');

            return self::FAILURE;
        }

        $user = new User([
            'real_name' => 'Leon Zapke',
            'email' => $email,
        ]);
        $user->id = 999999;

        Mail::to($email)->send(new WelcomeMail($user));
        Mail::to($email)->send(new LoginAlertMail(
            user: $user,
            provider: 'email_password',
            deviceName: 'android-test-device',
            ipAddress: '203.0.113.42',
            userAgent: 'QuestifyTest/1.0 Android',
            loggedInAt: now()->toIso8601String(),
        ));
        Mail::to($email)->send(new LoginAlertMail(
            user: $user,
            provider: 'google_mobile',
            deviceName: 'pixel-google-signin',
            ipAddress: '203.0.113.43',
            userAgent: 'QuestifyTest/1.0 Android Google',
            loggedInAt: now()->toIso8601String(),
        ));

        $user->notify(new ResetPasswordNotification('preview-reset-token-123'));

        Mail::to($email)->send(new PasswordChangedMail(
            user: $user,
            changedAt: now()->toIso8601String(),
        ));

        $this->info('Alle Auth-E-Mail-Templates wurden versendet.');

        return self::SUCCESS;
    }
}
