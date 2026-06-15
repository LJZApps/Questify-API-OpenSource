<?php

use App\Models\User;
use App\Models\PlayerStats;
use Laravel\Sanctum\Sanctum;
use Illuminate\Support\Carbon;

test('sync can update player stats', function () {
    $user = User::factory()->create();
    $stats = PlayerStats::factory()->create([
        'user_id' => $user->id,
        'level' => 1,
        'xp' => 10,
        'updated_at' => now()->subMinutes(10)
    ]);

    Sanctum::actingAs($user);

    $payload = [
        'player_stats' => [
            'level' => 2,
            'xp' => 100,
            'points' => 50,
            'current_hp' => 80,
            'max_hp' => 100,
            'status' => 'NORMAL',
        ],
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ];

    $response = $this->postJson('/api/v1/sync', $payload);

    $response->assertStatus(200);

    $stats->refresh();
    // Level, XP and Points should NOT be updated directly via player_stats
    expect($stats->level)->toBe(1);
    expect($stats->xp)->toBe(10);
    expect($stats->points)->toBe(0);
    // Other stats should still be updated
    expect($stats->current_hp)->toBe(80);
    expect($stats->max_hp)->toBe(100);

    // Should return player_stats in response to confirm server-side fields (level, xp, points)
    $response->assertJsonPath('player_stats.level', 1);
    $response->assertJsonPath('player_stats.xp', 10);
    $response->assertJsonPath('player_stats.current_hp', 80);
});

test('sync returns server-side player stats changes', function () {
    $user = User::factory()->create();
    $stats = PlayerStats::factory()->create([
        'user_id' => $user->id,
        'level' => 5,
        'updated_at' => now()->subMinutes(1) // Recently updated
    ]);

    Sanctum::actingAs($user);

    $payload = [
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ];

    $response = $this->postJson('/api/v1/sync', $payload);

    $response->assertStatus(200)
        ->assertJsonPath('player_stats.level', 5);
});

test('sync does not return old player stats changes', function () {
    $user = User::factory()->create();
    $stats = PlayerStats::factory()->create([
        'user_id' => $user->id,
        'level' => 5,
        'updated_at' => now()->subMinutes(10) // Old update
    ]);

    Sanctum::actingAs($user);

    $payload = [
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ];

    $response = $this->postJson('/api/v1/sync', $payload);

    $response->assertStatus(200)
        ->assertJsonPath('player_stats', null);
});

// ── Tier names (Level renaming) ──────────────────────────────────────────────

test('sync stores custom tier names from client', function () {
    $user = User::factory()->create();
    PlayerStats::factory()->create([
        'user_id' => $user->id,
        'updated_at' => now()->subMinutes(10),
    ]);

    Sanctum::actingAs($user);

    $tierNames = [
        '0' => 'Krieger',
        '1' => 'Magier',
        '2' => 'Paladin',
    ];

    $response = $this->postJson('/api/v1/sync', [
        'player_stats' => [
            'current_hp' => 100,
            'max_hp' => 100,
            'status' => 'NORMAL',
            'custom_tier_names' => $tierNames,
        ],
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ]);

    $response->assertStatus(200);

    $stats = $user->playerStats()->first();
    expect($stats->custom_tier_names)->toBe($tierNames);
});

test('sync returns custom tier names in response', function () {
    $user = User::factory()->create();
    $tierNames = ['0' => 'Jäger', '5' => 'Held'];
    PlayerStats::factory()->create([
        'user_id' => $user->id,
        'custom_tier_names' => $tierNames,
        'updated_at' => now()->subMinutes(1),
    ]);

    Sanctum::actingAs($user);

    $response = $this->postJson('/api/v1/sync', [
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ]);

    $response->assertStatus(200);
    $response->assertJsonPath('player_stats.custom_tier_names.0', 'Jäger');
    $response->assertJsonPath('player_stats.custom_tier_names.5', 'Held');
});

test('sync overwrites tier names with latest client data', function () {
    $user = User::factory()->create();
    PlayerStats::factory()->create([
        'user_id' => $user->id,
        'custom_tier_names' => json_encode(['0' => 'Alt']),
        'updated_at' => now()->subMinutes(10),
    ]);

    Sanctum::actingAs($user);

    $response = $this->postJson('/api/v1/sync', [
        'player_stats' => [
            'current_hp' => 90,
            'max_hp' => 100,
            'status' => 'NORMAL',
            'custom_tier_names' => ['0' => 'Neu', '1' => 'Krieger'],
        ],
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ]);

    $response->assertStatus(200);

    $stats = $user->playerStats()->first();
    expect($stats->custom_tier_names['0'])->toBe('Neu');
    expect($stats->custom_tier_names['1'])->toBe('Krieger');
});

test('sync allows empty custom tier names to reset all tiers', function () {
    $user = User::factory()->create();
    PlayerStats::factory()->create([
        'user_id' => $user->id,
        'custom_tier_names' => json_encode(['0' => 'Krieger', '1' => 'Magier']),
        'updated_at' => now()->subMinutes(10),
    ]);

    Sanctum::actingAs($user);

    $response = $this->postJson('/api/v1/sync', [
        'player_stats' => [
            'current_hp' => 100,
            'max_hp' => 100,
            'status' => 'NORMAL',
            'custom_tier_names' => [],
        ],
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ]);

    $response->assertStatus(200);

    $stats = $user->playerStats()->first();
    expect($stats->custom_tier_names)->toBe([]);
});

test('sync does not change tier names when not provided', function () {
    $user = User::factory()->create();
    $originalTierNames = ['0' => 'Wanderer', '9' => 'Legende'];
    PlayerStats::factory()->create([
        'user_id' => $user->id,
        'custom_tier_names' => $originalTierNames,
        'updated_at' => now()->subMinutes(10),
    ]);

    Sanctum::actingAs($user);

    $response = $this->postJson('/api/v1/sync', [
        'player_stats' => [
            'current_hp' => 80,
            'max_hp' => 100,
            'status' => 'NORMAL',
            // custom_tier_names intentionally omitted
        ],
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ]);

    $response->assertStatus(200);

    $stats = $user->playerStats()->first();
    expect($stats->custom_tier_names)->toBe($originalTierNames);
});

test('sync rejects tier names with values that are too long', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $response = $this->postJson('/api/v1/sync', [
        'player_stats' => [
            'current_hp' => 100,
            'max_hp' => 100,
            'status' => 'NORMAL',
            'custom_tier_names' => [
                '0' => str_repeat('x', 51), // exceeds max:50
            ],
        ],
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ]);

    $response->assertStatus(422);
});

test('sync level and xp are not overwritten by client even with tier names', function () {
    $user = User::factory()->create();
    PlayerStats::factory()->create([
        'user_id' => $user->id,
        'level' => 3,
        'xp' => 75,
        'updated_at' => now()->subMinutes(10),
    ]);

    Sanctum::actingAs($user);

    $response = $this->postJson('/api/v1/sync', [
        'player_stats' => [
            'level' => 99,
            'xp' => 9999,
            'current_hp' => 100,
            'max_hp' => 100,
            'status' => 'NORMAL',
            'custom_tier_names' => ['0' => 'Krieger'],
        ],
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ]);

    $response->assertStatus(200);

    $stats = $user->playerStats()->first();
    expect($stats->level)->toBe(3);
    expect($stats->xp)->toBe(75);
    expect($stats->custom_tier_names['0'])->toBe('Krieger');
});

test('sync stores difficulty emojis', function () {
    $user = User::factory()->create();
    PlayerStats::factory()->create([
        'user_id' => $user->id,
        'updated_at' => now()->subMinutes(10),
    ]);

    Sanctum::actingAs($user);

    $emojis = [
        'EASY' => '🌱',
        'MEDIUM' => '🔥',
        'HARD' => '💀',
    ];

    $response = $this->postJson('/api/v1/sync', [
        'player_stats' => [
            'current_hp' => 100,
            'max_hp' => 100,
            'status' => 'NORMAL',
            'difficulty_emojis' => $emojis,
        ],
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ]);

    $response->assertStatus(200);

    $stats = $user->playerStats()->first();
    expect($stats->difficulty_emojis)->toBe($emojis);
});

test('sync returns difficulty emojis in response', function () {
    $user = User::factory()->create();
    $emojis = ['EASY' => '🌱', 'HARD' => '💀'];
    PlayerStats::factory()->create([
        'user_id' => $user->id,
        'difficulty_emojis' => $emojis,
        'updated_at' => now()->subMinutes(1),
    ]);

    Sanctum::actingAs($user);

    $response = $this->postJson('/api/v1/sync', [
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ]);

    $response->assertStatus(200);
    $response->assertJsonPath('player_stats.difficulty_emojis.EASY', '🌱');
    $response->assertJsonPath('player_stats.difficulty_emojis.HARD', '💀');
});

test('sync allows empty difficulty emojis to reset', function () {
    $user = User::factory()->create();
    PlayerStats::factory()->create([
        'user_id' => $user->id,
        'difficulty_emojis' => json_encode(['EASY' => '🌱', 'HARD' => '💀']),
        'updated_at' => now()->subMinutes(10),
    ]);

    Sanctum::actingAs($user);

    $response = $this->postJson('/api/v1/sync', [
        'player_stats' => [
            'current_hp' => 100,
            'max_hp' => 100,
            'status' => 'NORMAL',
            'difficulty_emojis' => [],
        ],
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ]);

    $response->assertStatus(200);

    $stats = $user->playerStats()->first();
    expect($stats->difficulty_emojis)->toBe([]);
});

test('sync does not change difficulty emojis when not provided', function () {
    $user = User::factory()->create();
    $original = ['EASY' => '🌱', 'MEDIUM' => '🔥'];
    PlayerStats::factory()->create([
        'user_id' => $user->id,
        'difficulty_emojis' => $original,
        'updated_at' => now()->subMinutes(10),
    ]);

    Sanctum::actingAs($user);

    $response = $this->postJson('/api/v1/sync', [
        'player_stats' => [
            'current_hp' => 80,
            'max_hp' => 100,
            'status' => 'NORMAL',
            // difficulty_emojis intentionally omitted
        ],
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ]);

    $response->assertStatus(200);

    $stats = $user->playerStats()->first();
    expect($stats->difficulty_emojis)->toBe($original);
});

test('sync rejects difficulty emojis with values that are too long', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $response = $this->postJson('/api/v1/sync', [
        'player_stats' => [
            'current_hp' => 100,
            'max_hp' => 100,
            'status' => 'NORMAL',
            'difficulty_emojis' => [
                'EASY' => str_repeat('x', 17), // exceeds max:16
            ],
        ],
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ]);

    $response->assertStatus(422);
});
