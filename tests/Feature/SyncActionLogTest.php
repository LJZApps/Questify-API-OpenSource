<?php

use App\Models\PlayerStats;
use App\Models\Quest;
use App\Models\ReminderEvent;
use App\Models\SubQuest;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Illuminate\Support\Carbon;

// ─── Basis-Belohnungen nach Schwierigkeit ─────────────────────────────────────

test('quest completion: EASY awards 15 xp and 3 points', function () {
    [$user, $stats, $quest] = questSetup('EASY');
    Sanctum::actingAs($user);

    syncComplete($this, $quest)->assertStatus(200);

    $stats->refresh();
    expect($stats->xp)->toBe(15);
    expect($stats->points)->toBe(3);
});

test('quest completion: MEDIUM awards 20 xp and 4 points', function () {
    [$user, $stats, $quest] = questSetup('MEDIUM');
    Sanctum::actingAs($user);

    syncComplete($this, $quest)->assertStatus(200);

    $stats->refresh();
    expect($stats->xp)->toBe(20);
    expect($stats->points)->toBe(4);
    $quest->refresh();
    expect($quest->done)->toBeTrue();
});

test('quest completion: HARD awards 25 xp and 5 points', function () {
    [$user, $stats, $quest] = questSetup('HARD');
    Sanctum::actingAs($user);

    syncComplete($this, $quest)->assertStatus(200);

    $stats->refresh();
    expect($stats->xp)->toBe(25);
    expect($stats->points)->toBe(5);
});

// ─── Doppel-Bonus: alle Subquests erledigt ────────────────────────────────────

test('double bonus: all subquests done doubles xp and points', function () {
    [$user, $stats, $quest] = questSetup('EASY');
    SubQuest::factory()->create(['quest_id' => $quest->id, 'is_done' => true]);
    SubQuest::factory()->create(['quest_id' => $quest->id, 'is_done' => true]);
    Sanctum::actingAs($user);

    syncComplete($this, $quest)->assertStatus(200);

    $stats->refresh();
    // EASY → 15 XP + 3 Pts, verdoppelt → 30 XP + 6 Pts
    expect($stats->xp)->toBe(30);
    expect($stats->points)->toBe(6);
});

test('double bonus: HARD with all subquests done gives 50 xp and 10 points', function () {
    [$user, $stats, $quest] = questSetup('HARD');
    SubQuest::factory()->create(['quest_id' => $quest->id, 'is_done' => true]);
    Sanctum::actingAs($user);

    syncComplete($this, $quest)->assertStatus(200);

    $stats->refresh();
    expect($stats->xp)->toBe(50);
    expect($stats->points)->toBe(10);
});

test('no double bonus: at least one subquest not done means standard reward', function () {
    [$user, $stats, $quest] = questSetup('MEDIUM');
    SubQuest::factory()->create(['quest_id' => $quest->id, 'is_done' => true]);
    SubQuest::factory()->create(['quest_id' => $quest->id, 'is_done' => false]);
    Sanctum::actingAs($user);

    syncComplete($this, $quest)->assertStatus(200);

    $stats->refresh();
    expect($stats->xp)->toBe(20);
    expect($stats->points)->toBe(4);
});

// ─── Doppel-Bonus: Sonderfälle Subquest-Status ───────────────────────────────

test('no double bonus: quest with no subquests gets standard reward', function () {
    [$user, $stats, $quest] = questSetup('EASY');
    // Keine Subquests
    Sanctum::actingAs($user);

    syncComplete($this, $quest)->assertStatus(200);

    $stats->refresh();
    expect($stats->xp)->toBe(15);
    expect($stats->points)->toBe(3);
});

test('double bonus: deleted subquests are excluded from the all-done check', function () {
    [$user, $stats, $quest] = questSetup('EASY');
    // 1 done + 1 soft-deleted → nicht-gelöschte alle done → Bonus
    SubQuest::factory()->create(['quest_id' => $quest->id, 'is_done' => true]);
    SubQuest::factory()->create(['quest_id' => $quest->id, 'is_done' => false, 'deleted_at' => now()]);
    Sanctum::actingAs($user);

    syncComplete($this, $quest)->assertStatus(200);

    $stats->refresh();
    expect($stats->xp)->toBe(30);
    expect($stats->points)->toBe(6);
});

test('no double bonus: if all subquests are deleted the bonus is skipped', function () {
    [$user, $stats, $quest] = questSetup('MEDIUM');
    // Alle Subquests gelöscht → isNotEmpty() false → kein Bonus
    SubQuest::factory()->create(['quest_id' => $quest->id, 'is_done' => true, 'deleted_at' => now()]);
    Sanctum::actingAs($user);

    syncComplete($this, $quest)->assertStatus(200);

    $stats->refresh();
    expect($stats->xp)->toBe(20);
    expect($stats->points)->toBe(4);
});

// ─── Schutz gegen doppelte Belohnungen ───────────────────────────────────────

test('already completed quest cannot be rewarded again', function () {
    $user  = User::factory()->create();
    $stats = PlayerStats::factory()->create(['user_id' => $user->id, 'xp' => 50, 'points' => 10]);
    $quest = Quest::factory()->create(['user_id' => $user->id, 'difficulty' => 'HARD', 'done' => true]);
    Sanctum::actingAs($user);

    syncComplete($this, $quest)->assertStatus(200);

    $stats->refresh();
    expect($stats->xp)->toBe(50);
    expect($stats->points)->toBe(10);
});

test('duplicate QUEST_COMPLETED entries in same request only reward once', function () {
    [$user, $stats, $quest] = questSetup('EASY');
    Sanctum::actingAs($user);

    $this->postJson('/api/v1/sync', [
        'action_log' => [
            ['type' => 'QUEST_COMPLETED', 'quest_uuid' => $quest->uuid, 'completed_at' => now()->toIso8601String()],
            ['type' => 'QUEST_COMPLETED', 'quest_uuid' => $quest->uuid, 'completed_at' => now()->toIso8601String()],
        ],
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ])->assertStatus(200);

    $stats->refresh();
    expect($stats->xp)->toBe(15);   // nur einmal
    expect($stats->points)->toBe(3);
});

test('future completed_at is rejected', function () {
    [$user, $stats, $quest] = questSetup('EASY');
    Sanctum::actingAs($user);

    $this->postJson('/api/v1/sync', [
        'action_log' => [[
            'type'         => 'QUEST_COMPLETED',
            'quest_uuid'   => $quest->uuid,
            'completed_at' => now()->addMinutes(10)->toIso8601String(), // zu weit in der Zukunft
        ]],
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ])->assertStatus(200);

    $stats->refresh();
    expect($stats->xp)->toBe(0);
    expect($stats->points)->toBe(0);
    $quest->refresh();
    expect($quest->done)->toBeFalse();
});

test('completed_at exactly 1 minute in the future is accepted', function () {
    [$user, $stats, $quest] = questSetup('EASY');
    Sanctum::actingAs($user);

    $this->postJson('/api/v1/sync', [
        'action_log' => [[
            'type'         => 'QUEST_COMPLETED',
            'quest_uuid'   => $quest->uuid,
            'completed_at' => now()->addMinute()->toIso8601String(),
        ]],
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ])->assertStatus(200);

    $stats->refresh();
    expect($stats->xp)->toBe(15);
});

// ─── Level-Up durch Quest-Abschluss ──────────────────────────────────────────

test('quest completion can trigger a level-up', function () {
    $user  = User::factory()->create();
    // Level 1: 100 XP benötigt; bei 90 XP → EASY (15) → Level-Up
    $stats = PlayerStats::factory()->create(['user_id' => $user->id, 'level' => 1, 'xp' => 90, 'points' => 0]);
    $quest = Quest::factory()->create(['user_id' => $user->id, 'difficulty' => 'EASY', 'done' => false]);
    Sanctum::actingAs($user);

    syncComplete($this, $quest)->assertStatus(200);

    $stats->refresh();
    expect($stats->level)->toBe(2);
    expect($stats->xp)->toBe(5); // 90 + 15 - 100 = 5
});

test('double bonus quest completion can also trigger a level-up', function () {
    $user  = User::factory()->create();
    // Level 1: 100 XP benötigt; bei 80 XP → EASY×2 (30) → Level-Up
    $stats = PlayerStats::factory()->create(['user_id' => $user->id, 'level' => 1, 'xp' => 80, 'points' => 0]);
    $quest = Quest::factory()->create(['user_id' => $user->id, 'difficulty' => 'EASY', 'done' => false]);
    SubQuest::factory()->create(['quest_id' => $quest->id, 'is_done' => true]);
    Sanctum::actingAs($user);

    syncComplete($this, $quest)->assertStatus(200);

    $stats->refresh();
    expect($stats->level)->toBe(2);
    expect($stats->xp)->toBe(10); // 80 + 30 - 100 = 10
});

test('no level-up event created when xp threshold not reached', function () {
    [$user, $stats, $quest] = questSetup('EASY');
    Sanctum::actingAs($user);

    syncComplete($this, $quest)->assertStatus(200);

    expect(ReminderEvent::where('user_id', $user->id)->where('trigger_type', 'level_up')->count())->toBe(0);
});

// ─── Hilfsfunktionen ──────────────────────────────────────────────────────────

function questSetup(string $difficulty): array
{
    $user  = User::factory()->create();
    $stats = PlayerStats::factory()->create(['user_id' => $user->id, 'level' => 1, 'xp' => 0, 'points' => 0]);
    $quest = Quest::factory()->create(['user_id' => $user->id, 'difficulty' => $difficulty, 'done' => false]);
    return [$user, $stats, $quest];
}

function syncComplete($test, Quest $quest): \Illuminate\Testing\TestResponse
{
    return $test->postJson('/api/v1/sync', [
        'action_log' => [[
            'type'         => 'QUEST_COMPLETED',
            'quest_uuid'   => $quest->uuid,
            'completed_at' => now()->toIso8601String(),
        ]],
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ]);
}
