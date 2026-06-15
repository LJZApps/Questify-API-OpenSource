<?php

use App\Mail\Auth\PasswordChangedMail;
use App\Models\RefreshToken;
use App\Models\User;
use App\Services\Auth\AuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

// ─── Helper ─────────────────────────────────────────────────────────────────

function createRefreshTokenForUser(User $user, string $deviceName, int $ttlDays = 90): string
{
    $plain = Str::random(80);
    RefreshToken::create([
        'user_id'     => $user->id,
        'token_hash'  => hash('sha256', $plain),
        'device_name' => $deviceName,
        'expires_at'  => now()->addDays($ttlDays),
    ]);
    return $plain;
}

// ─── Token-Pair in Responses ─────────────────────────────────────────────────

test('login response contains access token and refresh token', function () {
    $user = User::factory()->create([
        'email' => 'morty@example.com',
        'password' => 'UltraSecure!123Aa',
    ]);

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => 'morty@example.com',
        'password' => 'UltraSecure!123Aa',
        'device_name' => 'android-morty',
    ]);

    $response->assertStatus(200)
        ->assertJsonStructure(['token', 'refresh_token', 'player_profile']);

    expect($response->json('refresh_token'))->toBeString()->not->toBeEmpty();
    expect($user->refreshTokens()->where('device_name', 'android-morty')->count())->toBe(1);
});

test('access token TTL is 7 days', function () {
    $user = User::factory()->create([
        'email' => 'ttl@example.com',
        'password' => 'UltraSecure!123Aa',
    ]);

    $this->postJson('/api/v1/auth/login', [
        'email' => 'ttl@example.com',
        'password' => 'UltraSecure!123Aa',
        'device_name' => 'android-ttl',
    ])->assertStatus(200);

    $accessToken = $user->tokens()->where('name', 'android-ttl')->first();
    $daysLeft = (int) round(now()->diffInDays($accessToken->expires_at));
    expect($daysLeft)->toBe(AuthService::ACCESS_TOKEN_TTL_DAYS);
});

test('refresh token TTL is 90 days', function () {
    $user = User::factory()->create([
        'email' => 'ttl90@example.com',
        'password' => 'UltraSecure!123Aa',
    ]);

    $this->postJson('/api/v1/auth/login', [
        'email' => 'ttl90@example.com',
        'password' => 'UltraSecure!123Aa',
        'device_name' => 'android-ttl90',
    ])->assertStatus(200);

    $refreshToken = $user->refreshTokens()->where('device_name', 'android-ttl90')->first();
    $daysLeft = (int) round(now()->diffInDays($refreshToken->expires_at));
    expect($daysLeft)->toBe(AuthService::REFRESH_TOKEN_TTL_DAYS);
});

// ─── Refresh Endpoint ────────────────────────────────────────────────────────

test('valid refresh token issues new token pair', function () {
    $user = User::factory()->create();
    $user->createToken('android-refresh');
    $plain = createRefreshTokenForUser($user, 'android-refresh');

    $response = $this->postJson('/api/v1/auth/refresh', [
        'refresh_token' => $plain,
        'device_name'   => 'android-refresh',
    ]);

    $response->assertStatus(200)
        ->assertJsonStructure(['token', 'refresh_token', 'player_profile']);

    expect($response->json('refresh_token'))->toBeString()->not->toBeEmpty();
    expect($response->json('refresh_token'))->not->toBe($plain);
});

test('refresh rotates both tokens — old refresh token is rejected afterwards', function () {
    $user = User::factory()->create();
    $user->createToken('android-rotate');
    $plain = createRefreshTokenForUser($user, 'android-rotate');

    // First refresh — must succeed
    $this->postJson('/api/v1/auth/refresh', [
        'refresh_token' => $plain,
        'device_name'   => 'android-rotate',
    ])->assertStatus(200);

    // Reuse old token — must be rejected (token rotation)
    $this->postJson('/api/v1/auth/refresh', [
        'refresh_token' => $plain,
        'device_name'   => 'android-rotate',
    ])->assertStatus(401);
});

test('new refresh token from rotation can be used for further refresh', function () {
    $user = User::factory()->create();
    $user->createToken('android-chain');
    $plain = createRefreshTokenForUser($user, 'android-chain');

    $first = $this->postJson('/api/v1/auth/refresh', [
        'refresh_token' => $plain,
        'device_name'   => 'android-chain',
    ]);
    $first->assertStatus(200);

    $second = $this->postJson('/api/v1/auth/refresh', [
        'refresh_token' => $first->json('refresh_token'),
        'device_name'   => 'android-chain',
    ]);
    $second->assertStatus(200)
        ->assertJsonStructure(['token', 'refresh_token']);
});

test('refresh with wrong device_name returns 401 and leaves original token intact', function () {
    $user = User::factory()->create();
    $user->createToken('android-device');
    $plain = createRefreshTokenForUser($user, 'android-device');

    $this->postJson('/api/v1/auth/refresh', [
        'refresh_token' => $plain,
        'device_name'   => 'ios-wrong-device',
    ])->assertStatus(401);

    // Original refresh token must still be intact
    expect($user->refreshTokens()->where('device_name', 'android-device')->count())->toBe(1);
});

test('refresh with invalid token returns 401', function () {
    $this->postJson('/api/v1/auth/refresh', [
        'refresh_token' => Str::random(80),
        'device_name'   => 'android-invalid',
    ])->assertStatus(401);
});

test('refresh with expired token returns 401', function () {
    $user = User::factory()->create();
    $user->createToken('android-expired');

    $plain = Str::random(80);
    RefreshToken::create([
        'user_id'     => $user->id,
        'token_hash'  => hash('sha256', $plain),
        'device_name' => 'android-expired',
        'expires_at'  => now()->subDay(),
    ]);

    $this->postJson('/api/v1/auth/refresh', [
        'refresh_token' => $plain,
        'device_name'   => 'android-expired',
    ])->assertStatus(401);
});

test('refresh only replaces tokens for the given device, not other devices', function () {
    $user = User::factory()->create();
    $user->createToken('android-a');
    $user->createToken('android-b');
    $plainA = createRefreshTokenForUser($user, 'android-a');
    createRefreshTokenForUser($user, 'android-b');

    $this->postJson('/api/v1/auth/refresh', [
        'refresh_token' => $plainA,
        'device_name'   => 'android-a',
    ])->assertStatus(200);

    // Device B tokens must still exist
    expect($user->tokens()->where('name', 'android-b')->count())->toBe(1);
    expect($user->refreshTokens()->where('device_name', 'android-b')->count())->toBe(1);
});

test('refresh endpoint is rate limited', function () {
    for ($i = 0; $i < 10; $i++) {
        $this->postJson('/api/v1/auth/refresh', [
            'refresh_token' => Str::random(80),
            'device_name'   => 'android-rl',
        ])->assertStatus(401);
    }

    $this->postJson('/api/v1/auth/refresh', [
        'refresh_token' => Str::random(80),
        'device_name'   => 'android-rl',
    ])->assertStatus(429);
});

// ─── Logout ──────────────────────────────────────────────────────────────────

test('logout deletes refresh token only for current device', function () {
    $user = User::factory()->create();
    $tokenA = $user->createToken('android-a')->plainTextToken;
    $user->createToken('android-b');
    createRefreshTokenForUser($user, 'android-a');
    createRefreshTokenForUser($user, 'android-b');

    $this->withToken($tokenA)
        ->postJson('/api/v1/auth/logout')
        ->assertStatus(200);

    expect($user->fresh()->tokens()->where('name', 'android-a')->count())->toBe(0);
    expect($user->fresh()->refreshTokens()->where('device_name', 'android-a')->count())->toBe(0);
    expect($user->fresh()->tokens()->where('name', 'android-b')->count())->toBe(1);
    expect($user->fresh()->refreshTokens()->where('device_name', 'android-b')->count())->toBe(1);
});

// ─── Password Reset ───────────────────────────────────────────────────────────

test('password reset invalidates all refresh tokens across all devices', function () {
    Mail::fake();

    $user = User::factory()->create([
        'email' => 'multi@example.com',
        'password' => 'OldPassword!123Aa',
    ]);
    $user->createToken('android-a');
    $user->createToken('android-b');
    createRefreshTokenForUser($user, 'android-a');
    createRefreshTokenForUser($user, 'android-b');

    $token = Password::broker()->createToken($user);

    $this->postJson('/api/v1/auth/reset-password', [
        'email' => 'multi@example.com',
        'token' => $token,
        'password' => 'NewPassword!123Aa',
        'password_confirmation' => 'NewPassword!123Aa',
    ])->assertStatus(200);

    expect($user->fresh()->tokens()->count())->toBe(0);
    expect($user->fresh()->refreshTokens()->count())->toBe(0);
});

// ─── Token Pair — issueTokenPair replaces existing ───────────────────────────

test('second login on same device replaces old refresh token', function () {
    $user = User::factory()->create([
        'email' => 'replace@example.com',
        'password' => 'UltraSecure!123Aa',
    ]);

    $this->postJson('/api/v1/auth/login', [
        'email' => 'replace@example.com',
        'password' => 'UltraSecure!123Aa',
        'device_name' => 'android-replace',
    ])->assertStatus(200);

    $firstRefreshHash = $user->refreshTokens()->first()->token_hash;

    $this->postJson('/api/v1/auth/login', [
        'email' => 'replace@example.com',
        'password' => 'UltraSecure!123Aa',
        'device_name' => 'android-replace',
    ])->assertStatus(200);

    expect($user->fresh()->refreshTokens()->where('device_name', 'android-replace')->count())->toBe(1);
    expect($user->fresh()->tokens()->where('name', 'android-replace')->count())->toBe(1);
    expect($user->fresh()->refreshTokens()->first()->token_hash)->not->toBe($firstRefreshHash);
});

// ─── Cascade Delete ───────────────────────────────────────────────────────────

test('refresh tokens are deleted when user is deleted', function () {
    $user = User::factory()->create();
    createRefreshTokenForUser($user, 'android-cascade');

    expect(RefreshToken::where('user_id', $user->id)->count())->toBe(1);

    $user->delete();

    expect(RefreshToken::where('user_id', $user->id)->count())->toBe(0);
});
