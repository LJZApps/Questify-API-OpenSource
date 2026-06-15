<?php

use App\Mail\Auth\PasswordChangedMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('password reset page loads with token and email', function () {
    $response = $this->get('/reset-password?token=test-token&email=rick@example.com');

    $response->assertStatus(200)
        ->assertInertia(fn (Assert $page) => $page
            ->component('Auth/ResetPassword')
            ->where('email', 'rick@example.com')
            ->where('token', 'test-token')
            ->where('supportEmail', config('mail.support.address'))
            ->where('submitUrl', route('password.reset.submit'))
        );
});

test('password reset success page loads as inertia page', function () {
    $response = $this->get(route('password.reset.success'));

    $response->assertStatus(200)
        ->assertInertia(fn (Assert $page) => $page
            ->component('Auth/ResetPasswordSuccess')
            ->where('supportEmail', config('mail.support.address'))
            ->where('appUrl', config('app.url'))
        );
});

test('password can be reset through web page', function () {
    Mail::fake();

    $user = User::factory()->create([
        'email' => 'webreset@example.com',
        'password' => 'OldPassword!123Aa',
    ]);

    $token = Password::broker()->createToken($user);

    $response = $this->post('/reset-password', [
        'email' => 'webreset@example.com',
        'token' => $token,
        'password' => 'NewPassword!123Aa',
        'password_confirmation' => 'NewPassword!123Aa',
    ]);

    $response->assertRedirect(route('password.reset.success'));

    $user->refresh();
    expect(Hash::check('NewPassword!123Aa', $user->password))->toBeTrue();

    Mail::assertSent(PasswordChangedMail::class, function (PasswordChangedMail $mail) use ($user) {
        return $mail->hasTo($user->email);
    });
});
