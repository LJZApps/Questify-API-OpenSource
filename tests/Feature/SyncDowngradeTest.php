<?php

use App\Models\User;
use App\Models\PlayerStats;
use Laravel\Sanctum\Sanctum;
use Illuminate\Support\Carbon;

test('sync does not downgrade player stats level (repro)', function () {
    $user = User::factory()->create();

    // Server has level 10, updated 5 minutes ago
    $stats = PlayerStats::factory()->create([
        'user_id' => $user->id,
        'level' => 10,
        'xp' => 1000,
        'updated_at' => now()->subMinutes(5)
    ]);

    Sanctum::actingAs($user);

    // Old tablet sends level 5, updated 10 minutes ago
    $payload = [
        'player_stats' => [
            'level' => 5,
            'xp' => 200,
            'updated_at' => now()->subMinutes(10)->toIso8601String(),
        ],
    ];

    $response = $this->postJson('/api/v1/sync', $payload);

    $response->assertStatus(200);

    $stats->refresh();

    // Level should still be 10 on server
    expect($stats->level)->toBe(10);

    // Response should contain the server's level 10 to inform the client
    $response->assertJsonPath('player_stats.level', 10);
});

test('sync does not downgrade quest status', function () {
    $user = User::factory()->create();
    $quest = \App\Models\Quest::factory()->create([
        'user_id' => $user->id,
        'title' => 'Important Quest',
        'done' => true,
        'updated_at' => now()->subMinutes(5)
    ]);

    Sanctum::actingAs($user);

    // Old tablet sends quest as NOT done, updated 10 minutes ago
    $payload = [
        'quests' => [
            [
                'uuid' => $quest->uuid,
                'title' => 'Important Quest',
                'difficulty' => 'EASY',
                'done' => false,
                'updated_at' => now()->subMinutes(10)->toIso8601String(),
            ]
        ],
    ];

    $response = $this->postJson('/api/v1/sync', $payload);

    $response->assertStatus(200);

    $quest->refresh();

    // Quest should still be done
    expect($quest->done)->toBeTrue();

    // Response should contain the server's quest status
    $response->assertJsonFragment([
        'uuid' => $quest->uuid,
        'done' => true,
    ]);
});
