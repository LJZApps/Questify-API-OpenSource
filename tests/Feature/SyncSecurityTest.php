<?php

namespace Tests\Feature;

use App\Models\Quest;
use App\Models\QuestCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SyncSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_cannot_inject_subquest_into_another_users_quest()
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        // Quest belonging to another user
        $otherQuest = Quest::factory()->create([
            'user_id' => $otherUser->id,
            'title' => 'Other User Quest'
        ]);

        $subQuestUuid = (string) Str::uuid7();

        $payload = [
            'sub_quests' => [
                [
                    'uuid' => $subQuestUuid,
                    'quest_uuid' => $otherQuest->uuid,
                    'text' => 'Injected SubQuest',
                    'is_done' => false,
                    'order_index' => 0,
                ]
            ]
        ];

        Sanctum::actingAs($user);
        $response = $this->postJson('/api/v1/sync', $payload);

        $response->assertStatus(200);

        // SubQuest should NOT be created or at least not linked to other user's quest
        $this->assertDatabaseMissing('sub_quests', [
            'uuid' => $subQuestUuid,
            'quest_id' => $otherQuest->id
        ]);
    }

    public function test_user_cannot_link_quest_to_another_users_category()
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        // Category belonging to another user
        $otherCategory = QuestCategory::factory()->create([
            'user_id' => $otherUser->id,
            'text' => 'Other User Category'
        ]);

        $questUuid = (string) Str::uuid7();

        $payload = [
            'quests' => [
                [
                    'uuid' => $questUuid,
                    'category_uuid' => $otherCategory->uuid,
                    'title' => 'New Quest with wrong category',
                    'difficulty' => 'EASY',
                ]
            ]
        ];

        Sanctum::actingAs($user);
        $response = $this->postJson('/api/v1/sync', $payload);

        $response->assertStatus(200);

        // Quest should be created but category_id should be null
        $this->assertDatabaseHas('quests', [
            'uuid' => $questUuid,
            'user_id' => $user->id,
            'category_id' => null
        ]);
    }
}
