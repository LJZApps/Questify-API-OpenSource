<?php

use App\Models\User;
use App\Models\Quest;
use App\Models\QuestCategory;
use Laravel\Sanctum\Sanctum;
use Illuminate\Support\Carbon;

test('sync echoes back sticky done correction for quests', function () {
    $user = User::factory()->create();
    $now = now();

    // 1. Server State: Quest is Done
    $quest = Quest::factory()->create([
        'user_id' => $user->id,
        'done' => true,
        'updated_at' => $now->copy()->subMinutes(10),
    ]);

    Sanctum::actingAs($user);

    // 2. Client State: Quest is Open (e.g. offline edit), Title changed
    $payload = [
        'quests' => [
            [
                'uuid' => $quest->uuid,
                'title' => 'Client Title Change',
                'difficulty' => 'EASY',
                'done' => false, // Client thinks it's open
                'updated_at' => $now->copy()->subMinutes(5)->toIso8601String(),
            ]
        ],
        'last_sync_timestamp' => $now->copy()->subMinutes(20)->toIso8601String(),
    ];

    $response = $this->postJson('/api/v1/sync', $payload);

    $response->assertStatus(200);

    // 3. Verify DB: Must be Done (Sticky Done) and have new Title
    $quest->refresh();
    expect($quest->done)->toBe(true);
    expect($quest->title)->toBe('Client Title Change');

    // 4. Verify Response: Must contain the quest with done=true (Dirty Echo)
    // Currently this fails because it's added to syncedUuids
    $responseQuests = $response->json('quests');
    $foundQuest = collect($responseQuests)->firstWhere('uuid', $quest->uuid);

    expect($foundQuest)->not->toBeNull();
    expect($foundQuest['done'])->toBe(true);
    expect($foundQuest['title'])->toBe('Client Title Change');
});

test('sync echoes back sticky delete correction for quests', function () {
    $user = User::factory()->create();
    $now = now();

    // 1. Server State: Quest is Deleted
    $quest = Quest::factory()->create([
        'user_id' => $user->id,
        'deleted_at' => $now->copy()->subMinutes(10),
        'updated_at' => $now->copy()->subMinutes(10),
    ]);

    Sanctum::actingAs($user);

    // 2. Client State: Quest is Active (e.g. update on old device)
    $payload = [
        'quests' => [
            [
                'uuid' => $quest->uuid,
                'title' => 'Zombie Quest',
                'difficulty' => 'EASY',
                'done' => false,
                'updated_at' => $now->copy()->subMinutes(5)->toIso8601String(),
                'deleted_at' => null,
            ]
        ],
        'last_sync_timestamp' => $now->copy()->subMinutes(20)->toIso8601String(),
    ];

    $response = $this->postJson('/api/v1/sync', $payload);

    $response->assertStatus(200);

    // 3. Verify DB: Must still be deleted
    $quest->refresh();
    expect($quest->deleted_at)->not->toBeNull();

    // 4. Verify Response: Must contain the quest as deleted
    $responseQuests = $response->json('quests');
    $foundQuest = collect($responseQuests)->firstWhere('uuid', $quest->uuid);

    expect($foundQuest)->not->toBeNull();
    expect($foundQuest['deleted_at'])->not->toBeNull();
});

test('sync echoes back sticky delete correction for categories', function () {
    $user = User::factory()->create();
    $now = now();

    // 1. Server State: Category is Deleted
    $category = QuestCategory::factory()->create([
        'user_id' => $user->id,
        'deleted_at' => $now->copy()->subMinutes(10),
        'updated_at' => $now->copy()->subMinutes(10),
    ]);

    Sanctum::actingAs($user);

    // 2. Client State: Category is Active
    $payload = [
        'categories' => [
            [
                'uuid' => $category->uuid,
                'text' => 'Zombie Category',
                'updated_at' => $now->copy()->subMinutes(5)->toIso8601String(),
                'deleted_at' => null,
            ]
        ],
        'last_sync_timestamp' => $now->copy()->subMinutes(20)->toIso8601String(),
    ];

    $response = $this->postJson('/api/v1/sync', $payload);

    $response->assertStatus(200);

    // 3. Verify DB: Must still be deleted
    $category->refresh();
    expect($category->deleted_at)->not->toBeNull();

    // 4. Verify Response: Must contain the category as deleted
    $responseCats = $response->json('categories');
    $foundCat = collect($responseCats)->firstWhere('uuid', $category->uuid);

    expect($foundCat)->not->toBeNull();
    expect($foundCat['deleted_at'])->not->toBeNull();
});
