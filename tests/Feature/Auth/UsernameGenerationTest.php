<?php

use App\Models\User;
use App\Services\UsernameGeneratorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

// ─── Registration endpoint ──────────────────────────────────────────────────

test('register sets a username automatically', function () {
    Mail::fake();

    $response = $this->postJson('/api/v1/auth/register', [
        'real_name'             => 'Leon Zapke',
        'email'                 => 'leon@example.com',
        'password'              => 'UltraSecure!123Aa',
        'password_confirmation' => 'UltraSecure!123Aa',
        'device_name'           => 'android-pixel',
    ]);

    $response->assertStatus(201);

    $username = $response->json('player_profile.username');
    expect($username)->not->toBeNull();
    expect(strlen($username))->toBeGreaterThanOrEqual(3);
    expect(strlen($username))->toBeLessThanOrEqual(20);
    expect($username)->toMatch('/^[a-zA-Z0-9_\-]+$/');
});

test('register returns needs_onboarding false when username is generated', function () {
    Mail::fake();

    $response = $this->postJson('/api/v1/auth/register', [
        'real_name'             => 'Maria García',
        'email'                 => 'maria@example.com',
        'password'              => 'UltraSecure!123Aa',
        'password_confirmation' => 'UltraSecure!123Aa',
        'device_name'           => 'android-pixel',
    ]);

    $response->assertStatus(201)
        ->assertJson(['player_profile' => ['needs_onboarding' => false]]);
});

test('two users with the same real name get different usernames', function () {
    Mail::fake();

    $payload = [
        'real_name'             => 'Max Mustermann',
        'password'              => 'UltraSecure!123Aa',
        'password_confirmation' => 'UltraSecure!123Aa',
        'device_name'           => 'android-pixel',
    ];

    $r1 = $this->postJson('/api/v1/auth/register', array_merge($payload, ['email' => 'max1@example.com']));
    $r2 = $this->postJson('/api/v1/auth/register', array_merge($payload, ['email' => 'max2@example.com']));

    $r1->assertStatus(201);
    $r2->assertStatus(201);

    expect($r1->json('player_profile.username'))
        ->not->toBe($r2->json('player_profile.username'));
});

// ─── UsernameGeneratorService unit tests ────────────────────────────────────

test('generator produces a valid username from a full name', function () {
    $service  = new UsernameGeneratorService();
    $username = $service->generate('Leon Zapke', 'leon@example.com');

    expect($username)->toMatch('/^[a-zA-Z0-9_\-]+$/');
    expect(strlen($username))->toBeGreaterThanOrEqual(3);
    expect(strlen($username))->toBeLessThanOrEqual(20);
    expect($username)->toStartWith('Leon');
});

test('generator falls back to email prefix when real name sanitizes to empty', function () {
    $service  = new UsernameGeneratorService();
    $username = $service->generate('李明', 'limingemail@example.com');

    expect($username)->toMatch('/^[a-zA-Z0-9_\-]+$/');
    expect(strlen($username))->toBeGreaterThanOrEqual(3);
});

test('generator handles single-word names', function () {
    $service  = new UsernameGeneratorService();
    $username = $service->generate('Bob', 'bob@example.com');

    expect($username)->toStartWith('Bob');
    expect(strlen($username))->toBeGreaterThanOrEqual(3);
});

test('generator avoids already-taken usernames', function () {
    User::factory()->create(['username' => 'LeonZ10']);
    User::factory()->create(['username' => 'LeonZ11']);
    User::factory()->create(['username' => 'LeonZ12']);

    $service  = new UsernameGeneratorService();
    $username = $service->generate('Leon Zapke', 'leon@example.com');

    expect($username)->not->toBe('LeonZ10');
    expect($username)->not->toBe('LeonZ11');
    expect($username)->not->toBe('LeonZ12');
    expect(strlen($username))->toBeGreaterThanOrEqual(3);
    expect(strlen($username))->toBeLessThanOrEqual(20);
});
