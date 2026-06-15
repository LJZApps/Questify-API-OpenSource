<?php

use App\Models\User;
use App\Models\FcmToken;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('a user can register an fcm token', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->postJson('/api/v1/fcm-token', [
            'token' => 'test-token',
            'device_name' => 'Pixel 8'
        ]);

    $response->assertStatus(200);
    $this->assertDatabaseHas('fcm_tokens', [
        'user_id' => $user->id,
        'token' => 'test-token',
        'device_name' => 'Pixel 8'
    ]);
});

test('token is reassigned if another user registers it', function () {
    $user1 = User::factory()->create();
    $user2 = User::factory()->create();

    FcmToken::create([
        'user_id' => $user1->id,
        'token' => 'shared-token',
        'device_name' => 'Device'
    ]);

    $response = $this->actingAs($user2)
        ->postJson('/api/v1/fcm-token', [
            'token' => 'shared-token',
            'device_name' => 'Device'
        ]);

    $response->assertStatus(200);
    $this->assertDatabaseHas('fcm_tokens', [
        'user_id' => $user2->id,
        'token' => 'shared-token'
    ]);
    $this->assertEquals(1, FcmToken::where('token', 'shared-token')->count());
});
