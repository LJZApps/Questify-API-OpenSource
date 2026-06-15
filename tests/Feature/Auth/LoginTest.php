<?php

use App\Mail\Auth\LoginAlertMail;
use App\Mail\Auth\PasswordChangedMail;
use App\Mail\Auth\WelcomeMail;
use App\Models\SocialAccount;
use App\Models\User;
use App\Notifications\Auth\ResetPasswordNotification;
use App\Services\Auth\GoogleIdTokenVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

uses(RefreshDatabase::class);

test('user can register with email and password', function () {
    Mail::fake();

    $response = $this->postJson('/api/v1/auth/register', [
        'real_name' => 'Rick Sanchez',
        'email' => 'RICK@EXAMPLE.COM',
        'password' => 'UltraSecure!123Aa',
        'password_confirmation' => 'UltraSecure!123Aa',
        'device_name' => 'android-pixel',
    ]);

    $response->assertStatus(201)
        ->assertJsonStructure([
            'token',
            'refresh_token',
            'player_profile' => ['id', 'username', 'level', 'needs_onboarding'],
        ])
        ->assertJson([
            'player_profile' => [
                'level' => 1,
                'needs_onboarding' => false,
            ],
        ]);

    expect($response->json('player_profile.username'))->not->toBeNull();

    $user = User::where('email', 'rick@example.com')->first();
    $token = $user?->tokens()->where('name', 'android-pixel')->first();

    expect($user)->not->toBeNull();
    expect(Hash::check('UltraSecure!123Aa', $user->password))->toBeTrue();
    expect($user->tokens()->where('name', 'android-pixel')->count())->toBe(1);
    expect($token?->expires_at)->not->toBeNull();
    expect($user->playerStats)->not->toBeNull();
    expect($user->refreshTokens()->where('device_name', 'android-pixel')->count())->toBe(1);
    Mail::assertSent(WelcomeMail::class, function (WelcomeMail $mail) use ($user) {
        return $mail->hasTo($user->email);
    });
});

test('register is blocked if email already exists', function () {
    $legacyUser = User::factory()->create([
        'google_sub' => null,
        'email' => 'legacy@example.com',
        'password' => null,
    ]);

    $response = $this->postJson('/api/v1/auth/register', [
        'real_name' => 'Morty Smith',
        'email' => 'legacy@example.com',
        'password' => 'UltraSecure!123Aa',
        'password_confirmation' => 'UltraSecure!123Aa',
        'device_name' => 'android-morty',
    ]);

    $response->assertStatus(422);

    expect(User::count())->toBe(1);
    expect($legacyUser->fresh()->password)->toBeNull();
});

test('user can login with email and password and rotate token by device', function () {
    Mail::fake();

    $user = User::factory()->create([
        'email' => 'summer@example.com',
        'password' => 'UltraSecure!123Aa',
    ]);

    $user->createToken('android-phone');
    $user->createToken('ios-phone');

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => 'SUMMER@example.com',
        'password' => 'UltraSecure!123Aa',
        'device_name' => 'android-phone',
    ]);

    $response->assertStatus(200)
        ->assertJsonStructure([
            'token',
            'refresh_token',
            'player_profile' => ['id', 'username', 'level', 'needs_onboarding'],
        ]);

    $user->refresh();
    expect($user->tokens()->where('name', 'android-phone')->count())->toBe(1);
    expect($user->tokens()->where('name', 'ios-phone')->count())->toBe(1);
    expect($user->refreshTokens()->where('device_name', 'android-phone')->count())->toBe(1);
    Mail::assertSent(LoginAlertMail::class, function (LoginAlertMail $mail) use ($user) {
        return $mail->hasTo($user->email)
            && $mail->provider === 'email_password'
            && $mail->deviceName === 'android-phone';
    });
});

test('login fails with invalid credentials', function () {
    User::factory()->create([
        'email' => 'beth@example.com',
        'password' => 'UltraSecure!123Aa',
    ]);

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => 'beth@example.com',
        'password' => 'wrong-password',
        'device_name' => 'android-beth',
    ]);

    $response->assertStatus(401);
});

test('login endpoint is rate limited', function () {
    User::factory()->create([
        'email' => 'jerry@example.com',
        'password' => 'UltraSecure!123Aa',
    ]);

    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/v1/auth/login', [
            'email' => 'jerry@example.com',
            'password' => 'bad-password',
            'device_name' => 'android-jerry',
        ])->assertStatus(401);
    }

    $this->postJson('/api/v1/auth/login', [
        'email' => 'jerry@example.com',
        'password' => 'bad-password',
        'device_name' => 'android-jerry',
    ])->assertStatus(429);
});

test('google mobile login creates a new user', function () {
    Mail::fake();

    $this->mock(GoogleIdTokenVerifier::class, function ($mock) {
        $mock->shouldReceive('verify')
            ->once()
            ->andReturn([
                'sub' => 'google-sub-123',
                'email' => 'birdperson@example.com',
                'email_verified' => true,
                'name' => 'Bird Person',
                'picture' => 'https://example.com/avatar.jpg',
            ]);
    });

    $response = $this->postJson('/api/v1/auth/google/mobile', [
        'id_token' => 'google-token',
        'device_name' => 'android-birdperson',
    ]);

    $response->assertStatus(200)
        ->assertJsonStructure([
            'token',
            'refresh_token',
            'player_profile' => ['id', 'username', 'level', 'needs_onboarding'],
        ]);

    $user = User::where('email', 'birdperson@example.com')->first();

    expect($user)->not->toBeNull();
    expect($user->google_sub)->toBeNull();
    expect(SocialAccount::where('provider', 'google')
        ->where('provider_user_id', 'google-sub-123')
        ->where('user_id', $user->id)
        ->exists())->toBeTrue();
    expect($user->avatar_url)->toBe('https://example.com/avatar.jpg');
    expect($user->email_verified_at)->not->toBeNull();
    expect($user->playerStats)->not->toBeNull();
    Mail::assertSent(LoginAlertMail::class, function (LoginAlertMail $mail) use ($user) {
        return $mail->hasTo($user->email)
            && $mail->provider === 'google_mobile'
            && $mail->deviceName === 'android-birdperson';
    });
});

test('google mobile login links existing email account', function () {
    $existing = User::factory()->create([
        'google_sub' => null,
        'email' => 'legacy@example.com',
        'password' => null,
        'avatar_url' => '/storage/avatars/custom.jpg',
    ]);

    $this->mock(GoogleIdTokenVerifier::class, function ($mock) {
        $mock->shouldReceive('verify')
            ->once()
            ->andReturn([
                'sub' => 'google-sub-legacy',
                'email' => 'legacy@example.com',
                'email_verified' => true,
                'name' => 'Legacy User',
                'picture' => 'https://example.com/google-avatar.jpg',
            ]);
    });

    $response = $this->postJson('/api/v1/auth/google/mobile', [
        'id_token' => 'google-token',
        'device_name' => 'android-legacy',
    ]);

    $response->assertStatus(200)
        ->assertJsonPath('player_profile.id', $existing->id);

    expect(User::count())->toBe(1);
    expect($existing->fresh()->google_sub)->toBeNull();
    expect(SocialAccount::where('provider', 'google')
        ->where('provider_user_id', 'google-sub-legacy')
        ->where('user_id', $existing->id)
        ->exists())->toBeTrue();
    expect($existing->fresh()->avatar_url)->toBe('/storage/avatars/custom.jpg');
});

test('google mobile login does not overwrite avatar for existing google user', function () {
    $existing = User::factory()->create([
        'google_sub' => 'google-sub-existing',
        'email' => 'existing-google@example.com',
        'avatar_url' => '/storage/avatars/existing.jpg',
    ]);

    $this->mock(GoogleIdTokenVerifier::class, function ($mock) {
        $mock->shouldReceive('verify')
            ->once()
            ->andReturn([
                'sub' => 'google-sub-existing',
                'email' => 'existing-google@example.com',
                'email_verified' => true,
                'name' => 'Existing Google User',
                'picture' => 'https://example.com/new-google.jpg',
            ]);
    });

    $this->postJson('/api/v1/auth/google/mobile', [
        'id_token' => 'google-token',
        'device_name' => 'android-existing',
    ])->assertStatus(200);

    expect($existing->fresh()->avatar_url)->toBe('/storage/avatars/existing.jpg');
});

test('google mobile login rejects unverified email claims', function () {
    $this->mock(GoogleIdTokenVerifier::class, function ($mock) {
        $mock->shouldReceive('verify')
            ->once()
            ->andReturn([
                'sub' => 'google-sub-x',
                'email' => 'unverified@example.com',
                'email_verified' => false,
            ]);
    });

    $response = $this->postJson('/api/v1/auth/google/mobile', [
        'id_token' => 'google-token',
        'device_name' => 'android-unverified',
    ]);

    $response->assertStatus(401);
});

test('google mobile login rejects invalid token', function () {
    $this->mock(GoogleIdTokenVerifier::class, function ($mock) {
        $mock->shouldReceive('verify')
            ->once()
            ->andReturnNull();
    });

    $response = $this->postJson('/api/v1/auth/google/mobile', [
        'id_token' => 'broken-google-token',
        'device_name' => 'android',
    ]);

    $response->assertStatus(401);
});

test('forgot password returns generic success and sends reset notification when user exists', function () {
    Notification::fake();

    $user = User::factory()->create([
        'email' => 'portal@example.com',
    ]);

    $response = $this->postJson('/api/v1/auth/forgot-password', [
        'email' => 'PORTAL@example.com',
    ]);

    $response->assertStatus(200)
        ->assertJson([
            'message' => 'If an account with this email exists, a reset link has been sent.',
        ]);

    Notification::assertSentTo($user, ResetPasswordNotification::class);
});

test('forgot password returns generic success when user does not exist', function () {
    Notification::fake();

    $response = $this->postJson('/api/v1/auth/forgot-password', [
        'email' => 'missing@example.com',
    ]);

    $response->assertStatus(200)
        ->assertJson([
            'message' => 'If an account with this email exists, a reset link has been sent.',
        ]);

    Notification::assertNothingSent();
});

test('user can reset password and all api tokens are invalidated', function () {
    Mail::fake();

    $user = User::factory()->create([
        'email' => 'squanchy@example.com',
        'password' => 'OldPassword!123Aa',
    ]);

    $user->createToken('android-squanchy');
    $user->refreshTokens()->create([
        'token_hash' => hash('sha256', 'some-refresh-token'),
        'device_name' => 'android-squanchy',
        'expires_at' => now()->addDays(90),
    ]);

    $token = Password::broker()->createToken($user);

    $response = $this->postJson('/api/v1/auth/reset-password', [
        'email' => 'SQUANCHY@example.com',
        'token' => $token,
        'password' => 'NewPassword!123Aa',
        'password_confirmation' => 'NewPassword!123Aa',
    ]);

    $response->assertStatus(200);

    $user->refresh();
    expect(Hash::check('NewPassword!123Aa', $user->password))->toBeTrue();
    expect($user->tokens()->count())->toBe(0);
    expect($user->refreshTokens()->count())->toBe(0);
    Mail::assertSent(PasswordChangedMail::class, function (PasswordChangedMail $mail) use ($user) {
        return $mail->hasTo($user->email);
    });
});

test('authenticated user can logout and revoke current token', function () {
    $user = User::factory()->create();
    $plainTextToken = $user->createToken('android-logout')->plainTextToken;
    $user->refreshTokens()->create([
        'token_hash' => hash('sha256', 'some-refresh-token'),
        'device_name' => 'android-logout',
        'expires_at' => now()->addDays(90),
    ]);

    $response = $this->withToken($plainTextToken)
        ->postJson('/api/v1/auth/logout');

    $response->assertStatus(200)
        ->assertJson(['message' => 'Logged out.']);

    expect($user->fresh()->tokens()->count())->toBe(0);
    expect($user->fresh()->refreshTokens()->count())->toBe(0);
});

test('omrix endpoint is removed', function () {
    $this->postJson('/api/v1/auth/omrix-login', [
        'access_token' => 'legacy-token',
    ])->assertStatus(404);
});
