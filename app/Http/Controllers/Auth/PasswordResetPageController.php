<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\AuthMailService;
use App\Services\Auth\AuthService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Inertia\Inertia;

class PasswordResetPageController extends Controller
{
    public function show(Request $request)
    {
        return Inertia::render('Auth/ResetPassword', [
            'email' => (string) $request->query('email', ''),
            'token' => (string) $request->query('token', ''),
            'supportEmail' => config('mail.support.address'),
            'submitUrl' => route('password.reset.submit'),
        ]);
    }

    public function update(
        Request $request,
        AuthService $authService,
        AuthMailService $authMailService,
    ) {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'password' => [
                'required',
                'string',
                'confirmed',
                PasswordRule::min(12)
                    ->letters()
                    ->mixedCase()
                    ->numbers()
                    ->symbols(),
            ],
        ]);

        $normalizedEmail = $authService->normalizeEmail($validated['email']);
        $resolvedEmail = User::query()
            ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
            ->value('email') ?? $normalizedEmail;

        $status = Password::reset([
            'email' => $resolvedEmail,
            'token' => $validated['token'],
            'password' => $validated['password'],
            'password_confirmation' => (string) $request->input('password_confirmation'),
        ], function (User $user, string $password) use ($authMailService): void {
            $user->forceFill(['password' => $password])->save();
            $user->tokens()->delete();
            $authMailService->sendPasswordChanged($user);

            event(new PasswordReset($user));
        });

        if ($status !== Password::PASSWORD_RESET) {
            return back()
                ->withErrors(['email' => __($status)])
                ->withInput([
                    'email' => $validated['email'],
                    'token' => $validated['token'],
                ]);
        }

        return redirect()->route('password.reset.success');
    }

    public function success()
    {
        return Inertia::render('Auth/ResetPasswordSuccess', [
            'supportEmail' => config('mail.support.address'),
            'appUrl' => config('app.url'),
        ]);
    }
}
