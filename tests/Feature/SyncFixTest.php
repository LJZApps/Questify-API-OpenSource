<?php

use App\Models\User;
use App\Models\Quest;
use App\Models\QuestCategory;
use App\Models\SubQuest;
use Laravel\Sanctum\Sanctum;
use Illuminate\Support\Carbon;

test('zombie data fix: deleted category stays deleted despite newer client update', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    // 1. Server: Category deleted at 12:00
    $deletedAt = Carbon::parse('2026-01-18 12:00:00');
    $category = QuestCategory::factory()->create([
        'user_id' => $user->id,
        'text' => 'Sport',
        'updated_at' => $deletedAt,
        'deleted_at' => $deletedAt,
    ]);

    // 2. Client sends update at 12:05 (Zombie attempt)
    $clientUpdateTime = Carbon::parse('2026-01-18 12:05:00');
    $payload = [
        'categories' => [
            [
                'uuid' => $category->uuid,
                'text' => 'Fitness', // Renamed
                'updated_at' => $clientUpdateTime->toIso8601String(),
                'deleted_at' => null, // Trying to restore
            ]
        ],
        'last_sync_timestamp' => Carbon::parse('2026-01-18 11:50:00')->toIso8601String(),
    ];

    $response = $this->postJson('/api/v1/sync', $payload);
    $response->assertStatus(200);

    // 3. Assert Server State: Must stay deleted, Text must stay "Sport" (ignored update)
    $category->refresh();
    expect($category->deleted_at)->not->toBeNull()
        ->and($category->deleted_at->toIso8601String())->toBe($deletedAt->toIso8601String())
        ->and($category->text)->toBe('Sport'); // Strict ignore

    // 4. Assert Echo: Server must send back the "correction" (deleted item)
    // The response structure: { categories: [...] }
    $serverCats = $response->json('categories');
    $syncedCat = collect($serverCats)->firstWhere('uuid', $category->uuid);

    expect($syncedCat)->not->toBeNull();
    expect($syncedCat['deleted_at'])->not->toBeNull();
    // updated_at should be newer than client's 12:05 or at least newer than lastSync
    // Actually, our code sets it to $now.
});

test('subquest list chaos fix: conflicting indices are normalized', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);
    $now = Carbon::now();

    $quest = Quest::factory()->create(['user_id' => $user->id]);

    // Send two subquests with same order_index 0
    $uuid1 = \Illuminate\Support\Str::uuid()->toString();
    $uuid2 = \Illuminate\Support\Str::uuid()->toString();

    $payload = [
        'sub_quests' => [
            [
                'uuid' => $uuid1,
                'quest_uuid' => $quest->uuid,
                'text' => 'Sub A',
                'order_index' => 0,
                'updated_at' => $now->toIso8601String(),
            ],
            [
                'uuid' => $uuid2,
                'quest_uuid' => $quest->uuid,
                'text' => 'Sub B',
                'order_index' => 0, // Collision!
                'updated_at' => $now->toIso8601String(),
            ]
        ],
        'last_sync_timestamp' => $now->subMinutes(5)->toIso8601String(),
    ];

    $response = $this->postJson('/api/v1/sync', $payload);
    $response->assertStatus(200);

    // Assert DB State: Indices must be 0 and 1
    $sub1 = SubQuest::where('uuid', $uuid1)->first();
    $sub2 = SubQuest::where('uuid', $uuid2)->first();

    expect($sub1)->not->toBeNull();
    expect($sub2)->not->toBeNull();

    $indices = [$sub1->order_index, $sub2->order_index];
    sort($indices);
    expect($indices)->toBe([0, 1]);

    // Assert Echo: At least one of them changed index, so it must be echoed back
    $serverSubs = $response->json('sub_quests');
    // We expect both to be echoed?
    // If Sub A was processed first (0), kept 0. Then Sub B (0) -> normalized to 1.
    // Sub A might stay 0. Sub B becomes 1.
    // But if we sort by uuid/updated_at, maybe order swaps.
    // Logic: Order by order_index ASC, updated_at ASC.
    // If both 0, updated_at same -> order is arbitrary (DB insert order?).
    // One will be 0, one 1. The one that changed from input (0) to 1 MUST be echoed.
    // If input was 0 and result is 0, strictly speaking no change, maybe not echoed?
    // But we removed from syncedUuids if changed.

    $uuidsInResponse = collect($serverSubs)->pluck('uuid')->toArray();
    // At least one should be there.
    expect(count($uuidsInResponse))->toBeGreaterThanOrEqual(1);
});
