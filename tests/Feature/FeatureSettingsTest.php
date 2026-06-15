<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

test('guest can fetch feature settings with x-device-id header', function () {
    $response = $this->withHeaders([
        'X-Device-ID' => 'device-123',
    ])->getJson('/api/v1/feature-settings');

    $response->assertStatus(200)
        ->assertJsonStructure([
            'features' => ['hub_ui', 'biometric_unlock', 'habit_feature', 'reorder_navigation_tabs'],
        ]);

    expect(array_keys($response->json('features')))->toBe(['hub_ui', 'biometric_unlock', 'habit_feature', 'reorder_navigation_tabs']);
    expect($response->json('features.hub_ui'))->toBeBool();
});

test('same x-device-id receives stable ab assignment', function () {
    $headers = ['X-Device-ID' => 'stable-device-abc'];

    $first = $this->withHeaders($headers)->getJson('/api/v1/feature-settings');
    $second = $this->withHeaders($headers)->getJson('/api/v1/feature-settings');

    $first->assertStatus(200);
    $second->assertStatus(200);

    expect($first->json('features.hub_ui'))->toBe($second->json('features.hub_ui'));
});

test('guest without x-device-id receives feature settings via fallback scope', function () {
    $response = $this->withHeaders([
        'User-Agent' => 'QuestifyTest/1.0',
    ])->getJson('/api/v1/feature-settings');

    $response->assertStatus(200)
        ->assertJsonStructure([
            'features' => ['hub_ui', 'biometric_unlock', 'habit_feature', 'reorder_navigation_tabs'],
        ]);

    expect(array_keys($response->json('features')))->toBe(['hub_ui', 'biometric_unlock', 'habit_feature', 'reorder_navigation_tabs']);
    expect($response->json('features.hub_ui'))->toBeBool();
});

test('invalid x-device-id header returns validation error', function () {
    $response = $this->withHeaders([
        'X-Device-ID' => 'invalid device id',
    ])->getJson('/api/v1/feature-settings');

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['X-Device-ID']);
});

test('authenticated users can fetch feature settings', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $response = $this->getJson('/api/v1/feature-settings');

    $response->assertStatus(200)
        ->assertJsonStructure([
            'features' => ['hub_ui', 'biometric_unlock', 'habit_feature', 'reorder_navigation_tabs'],
        ]);

    expect(array_keys($response->json('features')))->toBe(['hub_ui', 'biometric_unlock', 'habit_feature', 'reorder_navigation_tabs']);
    expect($response->json('features.hub_ui'))->toBeBool();
});
