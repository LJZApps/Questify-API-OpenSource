<?php

namespace App\Services\Auth;

use App\Mail\Auth\LoginAlertMail;
use App\Mail\Auth\PasswordChangedMail;
use App\Mail\Auth\WelcomeMail;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class AuthMailService
{
    public function sendWelcome(User $user): void
    {
        $this->sendSafely(function () use ($user): void {
            Mail::to($user->email)->send(new WelcomeMail($user));
        }, 'welcome_email_failed', ['user_id' => $user->id]);
    }

    public function sendLoginAlert(
        User $user,
        string $provider,
        string $deviceName,
        ?string $ipAddress,
        ?string $userAgent,
    ): void {
        $this->sendSafely(function () use ($user, $provider, $deviceName, $ipAddress, $userAgent): void {
            Mail::to($user->email)->send(new LoginAlertMail(
                user: $user,
                provider: $provider,
                deviceName: $deviceName,
                ipAddress: $ipAddress,
                userAgent: $userAgent,
                loggedInAt: now()->toIso8601String(),
            ));
        }, 'login_alert_email_failed', ['user_id' => $user->id, 'provider' => $provider]);
    }

    public function sendPasswordChanged(User $user): void
    {
        $this->sendSafely(function () use ($user): void {
            Mail::to($user->email)->send(new PasswordChangedMail($user, now()->toIso8601String()));
        }, 'password_changed_email_failed', ['user_id' => $user->id]);
    }

    private function sendSafely(callable $callback, string $logMessage, array $context): void
    {
        if (empty($context['user_id'])) {
            return;
        }

        try {
            $callback();
        } catch (\Throwable $exception) {
            Log::warning($logMessage, [
                ...$context,
                'exception' => $exception->getMessage(),
            ]);
        }
    }
}
