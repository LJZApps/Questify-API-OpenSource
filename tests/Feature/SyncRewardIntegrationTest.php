<?php

/**
 * Integrations-Tests: Zusammenspiel von SubQuest-Rewards und Quest-Completion-Bonus
 * in einem einzigen Sync-Request.
 */

use App\Models\PlayerStats;
use App\Models\Quest;
use App\Models\SubQuest;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

// ─── SubQuest-Reward + Quest-Doppelbonus im selben Request ───────────────────

test('subquest reward and quest double bonus stack in the same sync', function () {
    $user  = User::factory()->create();
    $stats = PlayerStats::factory()->create(['user_id' => $user->id, 'level' => 1, 'xp' => 0, 'points' => 0]);
    $quest = Quest::factory()->create(['user_id' => $user->id, 'difficulty' => 'EASY', 'done' => false]);
    $sq    = SubQuest::factory()->create(['quest_id' => $quest->id, 'is_done' => false]);
    Sanctum::actingAs($user);

    // In einem einzigen Sync: Subquest als done markieren UND Quest abschließen
    $this->postJson('/api/v1/sync', [
        'sub_quests' => [[
            'uuid'        => $sq->uuid,
            'quest_uuid'  => $quest->uuid,
            'text'        => $sq->text,
            'is_done'     => true,
            'order_index' => 0,
            'updated_at'  => now()->addSecond()->toIso8601String(),
        ]],
        'action_log' => [[
            'type'         => 'QUEST_COMPLETED',
            'quest_uuid'   => $quest->uuid,
            'completed_at' => now()->toIso8601String(),
        ]],
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ])->assertStatus(200);

    $stats->refresh();
    // SubQuestSyncHandler läuft vor ActionLogSyncHandler:
    // 1. Subquest-Reward: EASY → +15 XP, +3 Pts
    // 2. Quest-Abschluss: SubQuestSyncHandler setzt is_done=true → ActionLogSyncHandler sieht alle Subquests done → Doppelbonus
    //    EASY×2 → +30 XP, +6 Pts
    // Gesamt: 15 + 30 = 45 XP, 3 + 6 = 9 Pts
    expect($stats->xp)->toBe(45);
    expect($stats->points)->toBe(9);
    $sq->refresh();
    expect($sq->rewarded_at)->not->toBeNull();
});

test('subquest reward does not affect quest completion eligibility', function () {
    $user  = User::factory()->create();
    $stats = PlayerStats::factory()->create(['user_id' => $user->id, 'xp' => 0, 'points' => 0]);
    $quest = Quest::factory()->create(['user_id' => $user->id, 'difficulty' => 'MEDIUM', 'done' => false]);
    $sq1   = SubQuest::factory()->create(['quest_id' => $quest->id, 'is_done' => false]);
    $sq2   = SubQuest::factory()->create(['quest_id' => $quest->id, 'is_done' => false]);
    Sanctum::actingAs($user);

    // Sync: beide Subquests done + Quest abschließen
    $this->postJson('/api/v1/sync', [
        'sub_quests' => [
            ['uuid' => $sq1->uuid, 'quest_uuid' => $quest->uuid, 'text' => $sq1->text, 'is_done' => true, 'order_index' => 0, 'updated_at' => now()->addSecond()->toIso8601String()],
            ['uuid' => $sq2->uuid, 'quest_uuid' => $quest->uuid, 'text' => $sq2->text, 'is_done' => true, 'order_index' => 1, 'updated_at' => now()->addSecond()->toIso8601String()],
        ],
        'action_log' => [[
            'type'         => 'QUEST_COMPLETED',
            'quest_uuid'   => $quest->uuid,
            'completed_at' => now()->toIso8601String(),
        ]],
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ])->assertStatus(200);

    $stats->refresh();
    // 2 × SubQuest MEDIUM = 2 × 20 = 40 XP, 2 × 4 = 8 Pts
    // Quest-Bonus MEDIUM × 2 (alle done) = 40 XP, 8 Pts
    // Gesamt: 80 XP, 16 Pts
    expect($stats->xp)->toBe(80);
    expect($stats->points)->toBe(16);
    $quest->refresh();
    expect($quest->done)->toBeTrue();
});

// ─── Bereits belohnte Subquests blockieren Quest-Doppelbonus nicht ────────────

test('already rewarded subquests still count for the double bonus check', function () {
    $user  = User::factory()->create();
    $stats = PlayerStats::factory()->create(['user_id' => $user->id, 'xp' => 0, 'points' => 0]);
    $quest = Quest::factory()->create(['user_id' => $user->id, 'difficulty' => 'HARD', 'done' => false]);
    // Subquest ist bereits done und rewarded (aus vorherigem Sync)
    SubQuest::factory()->create(['quest_id' => $quest->id, 'is_done' => true, 'rewarded_at' => now()->subHour()]);
    Sanctum::actingAs($user);

    // Nur Quest abschließen, kein Sub-Quest-Sync
    $this->postJson('/api/v1/sync', [
        'action_log' => [[
            'type'         => 'QUEST_COMPLETED',
            'quest_uuid'   => $quest->uuid,
            'completed_at' => now()->toIso8601String(),
        ]],
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ])->assertStatus(200);

    $stats->refresh();
    // Subquest is_done=true (unabhängig von rewarded_at) → Doppelbonus gilt
    // HARD × 2 = 50 XP, 10 Pts
    expect($stats->xp)->toBe(50);
    expect($stats->points)->toBe(10);
});

// ─── Schutz: Quest bereits erledigt, Subquest wird nochmals gesendet ──────────

test('no extra reward when quest already done and subquest re-synced as done', function () {
    $user  = User::factory()->create();
    $stats = PlayerStats::factory()->create(['user_id' => $user->id, 'xp' => 30, 'points' => 6]);
    $quest = Quest::factory()->create(['user_id' => $user->id, 'difficulty' => 'EASY', 'done' => true]);
    $sq    = SubQuest::factory()->create(['quest_id' => $quest->id, 'is_done' => true, 'rewarded_at' => now()->subHour()]);
    Sanctum::actingAs($user);

    // Client sendet erneut: Subquest done + Quest COMPLETED action_log
    $this->postJson('/api/v1/sync', [
        'sub_quests' => [[
            'uuid'        => $sq->uuid,
            'quest_uuid'  => $quest->uuid,
            'text'        => $sq->text,
            'is_done'     => true,
            'order_index' => 0,
            'updated_at'  => now()->addSecond()->toIso8601String(),
        ]],
        'action_log' => [[
            'type'         => 'QUEST_COMPLETED',
            'quest_uuid'   => $quest->uuid,
            'completed_at' => now()->toIso8601String(),
        ]],
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ])->assertStatus(200);

    $stats->refresh();
    // Kein zusätzlicher Reward: Subquest rewarded_at gesetzt, Quest bereits done
    expect($stats->xp)->toBe(30);
    expect($stats->points)->toBe(6);
});

// ─── Verschiedene User-Isolation ─────────────────────────────────────────────

test('subquest rewards are isolated per user', function () {
    $user1  = User::factory()->create();
    $stats1 = PlayerStats::factory()->create(['user_id' => $user1->id, 'xp' => 0, 'points' => 0]);
    $quest1 = Quest::factory()->create(['user_id' => $user1->id, 'difficulty' => 'EASY']);
    $sq1    = SubQuest::factory()->create(['quest_id' => $quest1->id, 'is_done' => false]);

    $user2  = User::factory()->create();
    $stats2 = PlayerStats::factory()->create(['user_id' => $user2->id, 'xp' => 0, 'points' => 0]);
    $quest2 = Quest::factory()->create(['user_id' => $user2->id, 'difficulty' => 'HARD']);
    $sq2    = SubQuest::factory()->create(['quest_id' => $quest2->id, 'is_done' => false]);

    // User 1 schließt Subquest ab
    Sanctum::actingAs($user1);
    $this->postJson('/api/v1/sync', [
        'sub_quests' => [['uuid' => $sq1->uuid, 'quest_uuid' => $quest1->uuid, 'text' => $sq1->text, 'is_done' => true, 'order_index' => 0, 'updated_at' => now()->addSecond()->toIso8601String()]],
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ])->assertStatus(200);

    $stats1->refresh();
    $stats2->refresh();
    expect($stats1->xp)->toBe(15);   // User 1 belohnt
    expect($stats2->xp)->toBe(0);    // User 2 unberührt
});
