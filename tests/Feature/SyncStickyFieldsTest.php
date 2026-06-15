<?php

use App\Models\User;
use App\Models\Quest;
use App\Models\QuestCategory;
use Laravel\Sanctum\Sanctum;
use Illuminate\Support\Carbon;

test('sticky fields (done, deleted_at) are merged even if server is newer', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $lastSync = now()->subMinutes(10);

    // 1. Quest am Server existiert
    $quest = Quest::factory()->create([
        'user_id' => $user->id,
        'title' => 'Server Title',
        'done' => false,
        'updated_at' => now()->subMinutes(5),
    ]);

    // 2. Client hat Quest lokal erledigt (nach last sync, aber zeitlich vor dem Server-Update)
    $clientUpdatedAt = now()->subMinutes(8);

    $payload = [
        'quests' => [
            [
                'uuid' => $quest->uuid,
                'title' => 'Client Title (Old)',
                'difficulty' => 'EASY',
                'done' => true, // Sticky action
                'updated_at' => $clientUpdatedAt->toIso8601String(),
            ]
        ],
        'last_sync_timestamp' => $lastSync->toIso8601String(),
    ];

    $response = $this->postJson('/api/v1/sync', $payload);
    $response->assertStatus(200);

    $quest->refresh();
    // Server Title sollte gewinnen (Zombie Fix)
    expect($quest->title)->toBe('Server Title');
    // Aber done=true sollte gemergt worden sein (Sticky)
    expect($quest->done)->toBe(true);
});

test('deleted_at is merged even if server is newer', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $lastSync = now()->subMinutes(10);

    $category = QuestCategory::factory()->create([
        'user_id' => $user->id,
        'text' => 'Server Text',
        'updated_at' => now()->subMinutes(5),
    ]);

    $clientUpdatedAt = now()->subMinutes(8);

    $payload = [
        'categories' => [
            [
                'uuid' => $category->uuid,
                'text' => 'Client Text (Old)',
                'deleted_at' => now()->toIso8601String(), // Sticky action
                'updated_at' => $clientUpdatedAt->toIso8601String(),
            ]
        ],
        'last_sync_timestamp' => $lastSync->toIso8601String(),
    ];

    $response = $this->postJson('/api/v1/sync', $payload);
    $response->assertStatus(200);

    $category->refresh();
    expect($category->text)->toBe('Server Text');
    expect($category->deleted_at)->not->toBeNull();
});
