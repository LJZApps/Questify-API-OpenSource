<?php

use App\Models\PlayerStats;
use App\Models\Quest;
use App\Models\ReminderEvent;
use App\Models\SubQuest;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

// ─── Difficulty-Varianten ────────────────────────────────────────────────────

test('subquest reward: EASY difficulty awards 15 xp and 3 points', function () {
    [$user, $stats, $quest, $subQuest] = subQuestSetup('EASY');
    Sanctum::actingAs($user);

    syncSubQuest($this, $quest, $subQuest, true);

    $stats->refresh();
    expect($stats->xp)->toBe(15);
    expect($stats->points)->toBe(3);
});

test('subquest reward: MEDIUM difficulty awards 20 xp and 4 points', function () {
    [$user, $stats, $quest, $subQuest] = subQuestSetup('MEDIUM');
    Sanctum::actingAs($user);

    syncSubQuest($this, $quest, $subQuest, true);

    $stats->refresh();
    expect($stats->xp)->toBe(20);
    expect($stats->points)->toBe(4);
});

test('subquest reward: HARD difficulty awards 25 xp and 5 points', function () {
    [$user, $stats, $quest, $subQuest] = subQuestSetup('HARD');
    Sanctum::actingAs($user);

    syncSubQuest($this, $quest, $subQuest, true);

    $stats->refresh();
    expect($stats->xp)->toBe(25);
    expect($stats->points)->toBe(5);
});

// ─── rewarded_at Tracking ────────────────────────────────────────────────────

test('subquest sets rewarded_at after first completion', function () {
    [$user, $stats, $quest, $subQuest] = subQuestSetup('EASY');
    Sanctum::actingAs($user);

    expect($subQuest->rewarded_at)->toBeNull();
    syncSubQuest($this, $quest, $subQuest, true);

    $subQuest->refresh();
    expect($subQuest->rewarded_at)->not->toBeNull();
});

test('rewarded_at is never reset when subquest is unchecked', function () {
    [$user, $stats, $quest, $subQuest] = subQuestSetup('EASY');
    Sanctum::actingAs($user);

    syncSubQuest($this, $quest, $subQuest, true);
    $subQuest->refresh();
    $rewardedAt = $subQuest->rewarded_at;

    syncSubQuest($this, $quest, $subQuest, false);

    $subQuest->refresh();
    expect($subQuest->rewarded_at->toIso8601String())->toBe($rewardedAt->toIso8601String());
});

// ─── Farming-Schutz ──────────────────────────────────────────────────────────

test('farming protection: unchecking and re-checking gives no second reward', function () {
    [$user, $stats, $quest, $subQuest] = subQuestSetup('HARD');
    Sanctum::actingAs($user);

    syncSubQuest($this, $quest, $subQuest, true);
    $stats->refresh();
    $xpAfterFirst  = $stats->xp;
    $ptsAfterFirst = $stats->points;

    syncSubQuest($this, $quest, $subQuest, false);
    syncSubQuest($this, $quest, $subQuest, true);

    $stats->refresh();
    expect($stats->xp)->toBe($xpAfterFirst);
    expect($stats->points)->toBe($ptsAfterFirst);
});

test('farming protection: re-syncing same done=true data gives no second reward', function () {
    [$user, $stats, $quest, $subQuest] = subQuestSetup('MEDIUM');
    Sanctum::actingAs($user);

    syncSubQuest($this, $quest, $subQuest, true);
    $stats->refresh();
    $xpSnapshot  = $stats->xp;
    $ptsSnapshot = $stats->points;

    // Selbe done=true Daten nochmal senden
    syncSubQuest($this, $quest, $subQuest, true);

    $stats->refresh();
    expect($stats->xp)->toBe($xpSnapshot);
    expect($stats->points)->toBe($ptsSnapshot);
});

// ─── Mehrere Subquests auf einmal ─────────────────────────────────────────────

test('completing multiple subquests in one sync awards each separately', function () {
    $user = User::factory()->create();
    $stats = PlayerStats::factory()->create(['user_id' => $user->id, 'xp' => 0, 'points' => 0]);
    $quest = Quest::factory()->create(['user_id' => $user->id, 'difficulty' => 'EASY']);
    $sq1 = SubQuest::factory()->create(['quest_id' => $quest->id, 'is_done' => false]);
    $sq2 = SubQuest::factory()->create(['quest_id' => $quest->id, 'is_done' => false]);
    Sanctum::actingAs($user);

    $this->postJson('/api/v1/sync', [
        'sub_quests' => [
            subQuestData($quest, $sq1, true),
            subQuestData($quest, $sq2, true),
        ],
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ])->assertStatus(200);

    $stats->refresh();
    // 2 × EASY = 2 × 15 XP = 30, 2 × 3 Pts = 6
    expect($stats->xp)->toBe(30);
    expect($stats->points)->toBe(6);
    expect(SubQuest::find($sq1->id)->rewarded_at)->not->toBeNull();
    expect(SubQuest::find($sq2->id)->rewarded_at)->not->toBeNull();
});

test('only newly completed subquests in a batch get rewarded', function () {
    $user = User::factory()->create();
    $stats = PlayerStats::factory()->create(['user_id' => $user->id, 'xp' => 0, 'points' => 0]);
    $quest = Quest::factory()->create(['user_id' => $user->id, 'difficulty' => 'MEDIUM']);
    $alreadyDone = SubQuest::factory()->create(['quest_id' => $quest->id, 'is_done' => true, 'rewarded_at' => now()]);
    $newlyDone   = SubQuest::factory()->create(['quest_id' => $quest->id, 'is_done' => false]);
    Sanctum::actingAs($user);

    $this->postJson('/api/v1/sync', [
        'sub_quests' => [
            subQuestData($quest, $alreadyDone, true),
            subQuestData($quest, $newlyDone, true),
        ],
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ])->assertStatus(200);

    $stats->refresh();
    // Nur $newlyDone bekommt Reward: MEDIUM = 20 XP, 4 Pts
    expect($stats->xp)->toBe(20);
    expect($stats->points)->toBe(4);
});

// ─── Conflict-Merge Branch (else-if) ─────────────────────────────────────────

test('subquest reward is awarded via conflict-merge branch when server data is newer', function () {
    $user  = User::factory()->create();
    $stats = PlayerStats::factory()->create(['user_id' => $user->id, 'xp' => 0, 'points' => 0]);
    $quest = Quest::factory()->create(['user_id' => $user->id, 'difficulty' => 'HARD']);
    // Server hat neuere updated_at als der Client
    $subQuest = SubQuest::factory()->create([
        'quest_id'   => $quest->id,
        'is_done'    => false,
        'updated_at' => now()->addMinutes(10),
    ]);
    Sanctum::actingAs($user);

    // Client-Timestamp ist älter als Server, aber neuer als lastSync
    $clientUpdatedAt = now()->addMinutes(1)->toIso8601String();
    $lastSync        = now()->subMinutes(5)->toIso8601String();

    $this->postJson('/api/v1/sync', [
        'sub_quests' => [[
            'uuid'        => $subQuest->uuid,
            'quest_uuid'  => $quest->uuid,
            'text'        => $subQuest->text,
            'is_done'     => true,
            'order_index' => 0,
            'updated_at'  => $clientUpdatedAt,
        ]],
        'last_sync_timestamp' => $lastSync,
    ])->assertStatus(200);

    $stats->refresh();
    expect($stats->xp)->toBe(25);
    expect($stats->points)->toBe(5);
    $subQuest->refresh();
    expect($subQuest->rewarded_at)->not->toBeNull();
});

test('conflict-merge branch does not reward if subquest was already rewarded', function () {
    $user  = User::factory()->create();
    $stats = PlayerStats::factory()->create(['user_id' => $user->id, 'xp' => 0, 'points' => 0]);
    $quest = Quest::factory()->create(['user_id' => $user->id, 'difficulty' => 'HARD']);
    $subQuest = SubQuest::factory()->create([
        'quest_id'    => $quest->id,
        'is_done'     => false,
        'rewarded_at' => now()->subHour(), // bereits belohnt
        'updated_at'  => now()->addMinutes(10),
    ]);
    Sanctum::actingAs($user);

    $this->postJson('/api/v1/sync', [
        'sub_quests' => [[
            'uuid'        => $subQuest->uuid,
            'quest_uuid'  => $quest->uuid,
            'text'        => $subQuest->text,
            'is_done'     => true,
            'order_index' => 0,
            'updated_at'  => now()->addMinutes(1)->toIso8601String(),
        ]],
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ])->assertStatus(200);

    $stats->refresh();
    expect($stats->xp)->toBe(0);
    expect($stats->points)->toBe(0);
});

// ─── Level-Up durch Subquest ─────────────────────────────────────────────────

test('completing a subquest can trigger a level-up', function () {
    $user  = User::factory()->create();
    // Level 1 benötigt 100 XP; wir haben 90 → 10 XP fehlen → EASY (15 XP) löst Level-Up aus
    $stats = PlayerStats::factory()->create(['user_id' => $user->id, 'level' => 1, 'xp' => 90, 'points' => 0]);
    $quest = Quest::factory()->create(['user_id' => $user->id, 'difficulty' => 'EASY']);
    $subQuest = SubQuest::factory()->create(['quest_id' => $quest->id, 'is_done' => false]);
    Sanctum::actingAs($user);

    syncSubQuest($this, $quest, $subQuest, true);

    $stats->refresh();
    expect($stats->level)->toBe(2);
    expect($stats->xp)->toBe(5); // 90 + 15 = 105; 105 - 100 = 5 Rest
});

test('level-up reminder event is not created when no level-up occurs', function () {
    [$user, $stats, $quest, $subQuest] = subQuestSetup('EASY');
    Sanctum::actingAs($user);

    syncSubQuest($this, $quest, $subQuest, true);

    expect(ReminderEvent::where('user_id', $user->id)->where('trigger_type', 'level_up')->count())->toBe(0);
});

// ─── Gelöschte Subquests ──────────────────────────────────────────────────────

test('deleted subquest does not receive a reward when completed', function () {
    $user  = User::factory()->create();
    $stats = PlayerStats::factory()->create(['user_id' => $user->id, 'xp' => 0, 'points' => 0]);
    $quest = Quest::factory()->create(['user_id' => $user->id, 'difficulty' => 'EASY']);
    $subQuest = SubQuest::factory()->create([
        'quest_id'   => $quest->id,
        'is_done'    => false,
        'deleted_at' => now()->subHour(), // bereits soft-deleted
    ]);
    Sanctum::actingAs($user);

    // Client versucht, gelöschte Subquest als done zu markieren
    $this->postJson('/api/v1/sync', [
        'sub_quests' => [[
            'uuid'        => $subQuest->uuid,
            'quest_uuid'  => $quest->uuid,
            'text'        => $subQuest->text,
            'is_done'     => true,
            'order_index' => 0,
            'updated_at'  => now()->addSecond()->toIso8601String(),
        ]],
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ])->assertStatus(200);

    // Sticky Delete verhindert Änderung → kein Reward
    $stats->refresh();
    expect($stats->xp)->toBe(0);
    expect($stats->points)->toBe(0);
});

// ─── Hilfsfunktionen ──────────────────────────────────────────────────────────

function subQuestSetup(string $difficulty): array
{
    $user     = User::factory()->create();
    $stats    = PlayerStats::factory()->create(['user_id' => $user->id, 'level' => 1, 'xp' => 0, 'points' => 0]);
    $quest    = Quest::factory()->create(['user_id' => $user->id, 'difficulty' => $difficulty]);
    $subQuest = SubQuest::factory()->create(['quest_id' => $quest->id, 'is_done' => false]);
    return [$user, $stats, $quest, $subQuest];
}

function syncSubQuest($test, Quest $quest, SubQuest $subQuest, bool $isDone): void
{
    $test->postJson('/api/v1/sync', [
        'sub_quests' => [subQuestData($quest, $subQuest, $isDone)],
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ])->assertStatus(200);
}

function subQuestData(Quest $quest, SubQuest $subQuest, bool $isDone): array
{
    return [
        'uuid'        => $subQuest->uuid,
        'quest_uuid'  => $quest->uuid,
        'text'        => $subQuest->text,
        'is_done'     => $isDone,
        'order_index' => $subQuest->order_index,
        'updated_at'  => now()->addSecond()->toIso8601String(),
    ];
}
