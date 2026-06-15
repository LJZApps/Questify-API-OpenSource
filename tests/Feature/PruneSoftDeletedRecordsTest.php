<?php

use App\Models\Quest;
use App\Models\SubQuest;
use App\Models\QuestCategory;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('it prunes soft deleted records older than 90 days', function () {
    $user = User::factory()->create();

    // Old records (91 days ago)
    $oldCategory = QuestCategory::factory()->create(['user_id' => $user->id, 'deleted_at' => now()->subDays(91)]);
    $oldQuest = Quest::factory()->create(['user_id' => $user->id, 'deleted_at' => now()->subDays(91)]);
    $oldSubQuest = SubQuest::factory()->create(['quest_id' => $oldQuest->id, 'deleted_at' => now()->subDays(91)]);

    // Recent records (89 days ago)
    $recentCategory = QuestCategory::factory()->create(['user_id' => $user->id, 'deleted_at' => now()->subDays(89)]);
    $recentQuest = Quest::factory()->create(['user_id' => $user->id, 'deleted_at' => now()->subDays(89)]);
    $recentSubQuest = SubQuest::factory()->create(['quest_id' => $recentQuest->id, 'deleted_at' => now()->subDays(89)]);

    // Active records
    $activeCategory = QuestCategory::factory()->create(['user_id' => $user->id]);

    Artisan::call('model:prune-soft-deleted');

    // Assert old records are force deleted
    $this->assertDatabaseMissing('quest_categories', ['id' => $oldCategory->id]);
    $this->assertDatabaseMissing('quests', ['id' => $oldQuest->id]);
    $this->assertDatabaseMissing('sub_quests', ['id' => $oldSubQuest->id]);

    // Assert recent records still exist (as soft deleted)
    $this->assertSoftDeleted('quest_categories', ['id' => $recentCategory->id]);
    $this->assertSoftDeleted('quests', ['id' => $recentQuest->id]);
    $this->assertSoftDeleted('sub_quests', ['id' => $recentSubQuest->id]);

    // Assert active records still exist
    $this->assertDatabaseHas('quest_categories', ['id' => $activeCategory->id]);
});

test('it prunes soft deleted records with custom days', function () {
    $user = User::factory()->create();

    $oldQuest = Quest::factory()->create(['user_id' => $user->id, 'deleted_at' => now()->subDays(31)]);
    $recentQuest = Quest::factory()->create(['user_id' => $user->id, 'deleted_at' => now()->subDays(29)]);

    Artisan::call('model:prune-soft-deleted', ['--days' => 30]);

    $this->assertDatabaseMissing('quests', ['id' => $oldQuest->id]);
    $this->assertSoftDeleted('quests', ['id' => $recentQuest->id]);
});
