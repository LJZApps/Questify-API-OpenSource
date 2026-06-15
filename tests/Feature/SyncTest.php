<?php

use App\Models\User;
use App\Models\Quest;
use App\Models\QuestCategory;
use App\Models\SubQuest;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

test('sync can create categories, quests and subquests', function () {
    $user = User::factory()->create();
    $categoryUuid = (string) Str::uuid7();
    $questUuid = (string) Str::uuid7();
    $subQuestUuid = (string) Str::uuid7();

    $payload = [
        'categories' => [
            [
                'uuid' => $categoryUuid,
                'text' => 'New Category',
                'updated_at' => now()->toIso8601String(),
            ]
        ],
        'quests' => [
            [
                'uuid' => $questUuid,
                'category_uuid' => $categoryUuid,
                'title' => 'New Quest',
                'difficulty' => 'EASY',
                'done' => false,
                'updated_at' => now()->toIso8601String(),
            ]
        ],
        'sub_quests' => [
            [
                'uuid' => $subQuestUuid,
                'quest_uuid' => $questUuid,
                'text' => 'New SubQuest',
                'is_done' => false,
                'order_index' => 0,
                'updated_at' => now()->toIso8601String(),
            ]
        ],
        'last_sync_timestamp' => null,
    ];

    Sanctum::actingAs($user);
    $response = $this->postJson('/api/v1/sync', $payload);

    $response->assertStatus(200);

    $this->assertDatabaseHas('quest_categories', ['uuid' => $categoryUuid, 'text' => 'New Category', 'user_id' => $user->id]);
    $this->assertDatabaseHas('quests', ['uuid' => $questUuid, 'title' => 'New Quest', 'user_id' => $user->id]);
    $this->assertDatabaseHas('sub_quests', ['uuid' => $subQuestUuid, 'text' => 'New SubQuest']);
});

test('sync can handle due_date', function () {
    $user = User::factory()->create();

    // 1. Test Client -> Server
    $questWithDateUuid = (string) Str::uuid7();
    $questWithoutDateUuid = (string) Str::uuid7();
    $dueDate = now()->addDays(5)->startOfSecond();

    $payload = [
        'quests' => [
            [
                'uuid' => $questWithDateUuid,
                'title' => 'Quest with due date',
                'difficulty' => 'MEDIUM',
                'due_date' => $dueDate->toIso8601String(),
                'updated_at' => now()->toIso8601String(),
            ],
            [
                'uuid' => $questWithoutDateUuid,
                'title' => 'Quest without due date',
                'difficulty' => 'EASY',
                'due_date' => null,
                'updated_at' => now()->toIso8601String(),
            ]
        ],
    ];

    Sanctum::actingAs($user);
    $response = $this->postJson('/api/v1/sync', $payload);

    $response->assertStatus(200);

    $this->assertDatabaseHas('quests', [
        'uuid' => $questWithDateUuid,
        'due_date' => $dueDate->format('Y-m-d H:i:s'),
    ]);
    $this->assertDatabaseHas('quests', [
        'uuid' => $questWithoutDateUuid,
        'due_date' => null,
    ]);

    // 2. Test Server -> Client (including the null case crash)
    // Create a quest on server that should be synced back
    $serverQuestUuid = (string) Str::uuid7();
    Quest::factory()->create([
        'user_id' => $user->id,
        'uuid' => $serverQuestUuid,
        'due_date' => null,
        'updated_at' => now()->subMinutes(1),
    ]);

    $payload = [
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ];

    $response = $this->postJson('/api/v1/sync', $payload);

    // This should NOT crash with 500 error
    $response->assertStatus(200);
    $response->assertJsonFragment([
        'uuid' => $serverQuestUuid,
        'due_date' => null,
    ]);
});

test('sync returns server changes since last sync', function () {
    $user = User::factory()->create();

    // In der Vergangenheit erstellt
    $category = QuestCategory::factory()->create([
        'user_id' => $user->id,
        'text' => 'Old Category',
        'updated_at' => now()->subMinutes(10)
    ]);

    // Kürzlich erstellt (nach last_sync)
    $newCategory = QuestCategory::factory()->create([
        'user_id' => $user->id,
        'text' => 'Server Change',
        'updated_at' => now()->subMinutes(2)
    ]);

    Sanctum::actingAs($user);

    $payload = [
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ];

    $response = $this->postJson('/api/v1/sync', $payload);

    $response->assertStatus(200)
        ->assertJsonFragment(['text' => 'Server Change'])
        ->assertJsonMissing(['text' => 'Old Category']);
});

test('sync can handle soft deletes', function () {
    $user = User::factory()->create();
    $category = QuestCategory::factory()->create(['user_id' => $user->id]);

    Sanctum::actingAs($user);

    $payload = [
        'categories' => [
            [
                'uuid' => $category->uuid,
                'text' => $category->text,
                'updated_at' => now()->toIso8601String(),
                'deleted_at' => now()->toIso8601String(),
            ]
        ]
    ];

    $response = $this->postJson('/api/v1/sync', $payload);

    $response->assertStatus(200);
    $this->assertSoftDeleted('quest_categories', ['id' => $category->id]);
});

test('sync does not return changes from other users', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    QuestCategory::factory()->create([
        'user_id' => $otherUser->id,
        'text' => 'Other User Category',
        'updated_at' => now()
    ]);

    Sanctum::actingAs($user);

    $payload = [
        'last_sync_timestamp' => now()->subMinutes(5)->toIso8601String(),
    ];

    $response = $this->postJson('/api/v1/sync', $payload);

    $response->assertStatus(200)
        ->assertJsonMissing(['text' => 'Other User Category']);
});

test('sync handles last wins with updated_at', function () {
    $user = User::factory()->create();
    $category = QuestCategory::factory()->create([
        'user_id' => $user->id,
        'text' => 'Original Text',
        'updated_at' => now()->subMinutes(10)
    ]);

    Sanctum::actingAs($user);

    $payload = [
        'categories' => [
            [
                'uuid' => $category->uuid,
                'text' => 'Client Text',
                'updated_at' => now()->toIso8601String(),
            ]
        ]
    ];

    $response = $this->postJson('/api/v1/sync', $payload);

    $response->assertStatus(200);
    $this->assertEquals('Client Text', $category->fresh()->text);
});
