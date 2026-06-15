<?php

use App\Models\Quest;
use App\Models\ReminderEvent;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

test('complete returns 404 for unknown quest uuid', function () {
    $user = User::factory()->create(['username' => 'tester']);
    Sanctum::actingAs($user);

    $this->postJson('/api/v1/quests/non-existent-uuid/complete')
        ->assertStatus(404);
});

test('complete returns 404 for quest owned by another user', function () {
    $owner   = User::factory()->create(['username' => 'owner']);
    $attacker = User::factory()->create(['username' => 'attacker']);
    $quest   = Quest::factory()->create(['user_id' => $owner->id]);
    Sanctum::actingAs($attacker);

    $this->postJson("/api/v1/quests/{$quest->uuid}/complete")
        ->assertStatus(404);
});

test('complete marks quest as done', function () {
    $user  = User::factory()->create(['username' => 'tester']);
    $quest = Quest::factory()->create(['user_id' => $user->id, 'done' => false]);
    Sanctum::actingAs($user);

    $this->postJson("/api/v1/quests/{$quest->uuid}/complete")
        ->assertStatus(200)
        ->assertJsonPath('message', 'Quest completed');

    expect($quest->fresh()->done)->toBeTrue();
});

test('complete returns 409 for already completed quest', function () {
    $user  = User::factory()->create(['username' => 'tester']);
    $quest = Quest::factory()->create(['user_id' => $user->id, 'done' => true]);
    Sanctum::actingAs($user);

    $this->postJson("/api/v1/quests/{$quest->uuid}/complete")
        ->assertStatus(409);
});

test('complete cancels pending reminder events for the quest', function () {
    $user  = User::factory()->create(['username' => 'tester']);
    $quest = Quest::factory()->create(['user_id' => $user->id, 'done' => false]);

    $pending = ReminderEvent::factory()->create([
        'user_id'    => $user->id,
        'quest_uuid' => $quest->uuid,
        'status'     => 'pending',
    ]);
    Sanctum::actingAs($user);

    $this->postJson("/api/v1/quests/{$quest->uuid}/complete")
        ->assertStatus(200);

    expect($pending->fresh()->status)->toBe('cancelled');
});

test('complete does not cancel delivered reminder events', function () {
    $user  = User::factory()->create(['username' => 'tester']);
    $quest = Quest::factory()->create(['user_id' => $user->id, 'done' => false]);

    $delivered = ReminderEvent::factory()->delivered()->create([
        'user_id'    => $user->id,
        'quest_uuid' => $quest->uuid,
    ]);
    Sanctum::actingAs($user);

    $this->postJson("/api/v1/quests/{$quest->uuid}/complete")
        ->assertStatus(200);

    expect($delivered->fresh()->status)->toBe('delivered');
});

test('complete requires authentication', function () {
    $user  = User::factory()->create(['username' => 'tester']);
    $quest = Quest::factory()->create(['user_id' => $user->id]);

    $this->postJson("/api/v1/quests/{$quest->uuid}/complete")
        ->assertStatus(401);
});
