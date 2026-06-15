<?php

use App\Models\FcmToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('logout deletes fcm token for the logged-out device', function () {
    $user = User::factory()->create();
    $token = $user->createToken('pixel-7')->plainTextToken;

    FcmToken::create([
        'user_id'     => $user->id,
        'token'       => 'fcm-token-pixel',
        'device_name' => 'pixel-7',
    ]);

    $this->withToken($token)
        ->postJson('/api/v1/auth/logout')
        ->assertOk();

    expect(FcmToken::where('user_id', $user->id)->count())->toBe(0);
});

test('logout does not delete fcm tokens of other devices', function () {
    $user = User::factory()->create();
    $token = $user->createToken('pixel-7')->plainTextToken;

    FcmToken::create([
        'user_id'     => $user->id,
        'token'       => 'fcm-token-pixel',
        'device_name' => 'pixel-7',
    ]);
    FcmToken::create([
        'user_id'     => $user->id,
        'token'       => 'fcm-token-tablet',
        'device_name' => 'tablet',
    ]);

    $this->withToken($token)
        ->postJson('/api/v1/auth/logout')
        ->assertOk();

    expect(FcmToken::where('user_id', $user->id)->count())->toBe(1);
    expect(FcmToken::where('device_name', 'tablet')->exists())->toBeTrue();
});

test('logout without fcm token does not fail', function () {
    $user = User::factory()->create();
    $token = $user->createToken('pixel-7')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/auth/logout')
        ->assertOk();
});
