<?php

use App\Models\ReminderEvent;
use App\Models\User;
use App\Models\UserReminderSetting;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;

// ──────────────────────────────────────────────
// Snooze
// ──────────────────────────────────────────────

test('snooze 15min schedules event 15 minutes from now', function () {
    Carbon::setTestNow(now());

    $user = User::factory()->create(['username' => 'tester']);
    $event = ReminderEvent::factory()->create(['user_id' => $user->id]);
    Sanctum::actingAs($user);

    $this->postJson("/api/v1/reminders/{$event->id}/snooze", ['duration' => '15min'])
        ->assertStatus(200);

    $snoozed = ReminderEvent::where('parent_event_id', $event->id)->first();
    expect($snoozed)->not->toBeNull();
    expect(now()->diffInMinutes($snoozed->scheduled_for))->toBeGreaterThanOrEqual(14)
        ->toBeLessThanOrEqual(16);
});

test('snooze 1h schedules event 1 hour from now', function () {
    Carbon::setTestNow(now());

    $user = User::factory()->create(['username' => 'tester']);
    $event = ReminderEvent::factory()->create(['user_id' => $user->id]);
    Sanctum::actingAs($user);

    $this->postJson("/api/v1/reminders/{$event->id}/snooze", ['duration' => '1h'])
        ->assertStatus(200);

    $snoozed = ReminderEvent::where('parent_event_id', $event->id)->first();
    expect(now()->diffInMinutes($snoozed->scheduled_for))->toBeGreaterThanOrEqual(59)
        ->toBeLessThanOrEqual(61);
});

test('snooze 3h schedules event 3 hours from now', function () {
    Carbon::setTestNow(now());

    $user = User::factory()->create(['username' => 'tester']);
    $event = ReminderEvent::factory()->create(['user_id' => $user->id]);
    Sanctum::actingAs($user);

    $this->postJson("/api/v1/reminders/{$event->id}/snooze", ['duration' => '3h'])
        ->assertStatus(200);

    $snoozed = ReminderEvent::where('parent_event_id', $event->id)->first();
    expect((int) round(now()->diffInHours($snoozed->scheduled_for)))->toBe(3);
});

test('snooze tomorrow schedules event at 9am next day', function () {
    Carbon::setTestNow(Carbon::parse('2026-05-14 14:00:00'));

    $user = User::factory()->create(['username' => 'tester']);
    $event = ReminderEvent::factory()->create(['user_id' => $user->id]);
    Sanctum::actingAs($user);

    $this->postJson("/api/v1/reminders/{$event->id}/snooze", ['duration' => 'tomorrow'])
        ->assertStatus(200);

    $snoozed = ReminderEvent::where('parent_event_id', $event->id)->first();
    expect($snoozed->scheduled_for->format('Y-m-d H:i'))->toBe('2026-05-15 09:00');
});

test('snooze decrements score by 0.05', function () {
    $user = User::factory()->create(['username' => 'tester']);
    $event = ReminderEvent::factory()->create(['user_id' => $user->id, 'score' => 0.6]);
    Sanctum::actingAs($user);

    $this->postJson("/api/v1/reminders/{$event->id}/snooze", ['duration' => '1h'])
        ->assertStatus(200);

    $snoozed = ReminderEvent::where('parent_event_id', $event->id)->first();
    expect(round($snoozed->score, 2))->toBe(0.55);
});

test('snooze score does not go below 0.1', function () {
    $user = User::factory()->create(['username' => 'tester']);
    $event = ReminderEvent::factory()->create(['user_id' => $user->id, 'score' => 0.1]);
    Sanctum::actingAs($user);

    $this->postJson("/api/v1/reminders/{$event->id}/snooze", ['duration' => '1h'])
        ->assertStatus(200);

    $snoozed = ReminderEvent::where('parent_event_id', $event->id)->first();
    expect($snoozed->score)->toBe(0.1);
});

test('snoozed event has correct parent_event_id', function () {
    $user = User::factory()->create(['username' => 'tester']);
    $event = ReminderEvent::factory()->create(['user_id' => $user->id]);
    Sanctum::actingAs($user);

    $this->postJson("/api/v1/reminders/{$event->id}/snooze", ['duration' => '1h'])
        ->assertStatus(200);

    $snoozed = ReminderEvent::where('parent_event_id', $event->id)->first();
    expect($snoozed->parent_event_id)->toBe($event->id);
});

test('snoozed event copies trigger_type quest_uuid and payload_json', function () {
    $user = User::factory()->create(['username' => 'tester']);
    $event = ReminderEvent::factory()->create([
        'user_id' => $user->id,
        'trigger_type' => 'deadline_proximity',
        'quest_uuid' => 'test-uuid-123',
        'payload_json' => ['quest_title' => 'My Quest'],
    ]);
    Sanctum::actingAs($user);

    $this->postJson("/api/v1/reminders/{$event->id}/snooze", ['duration' => '1h'])
        ->assertStatus(200);

    $snoozed = ReminderEvent::where('parent_event_id', $event->id)->first();
    expect($snoozed->trigger_type)->toBe('deadline_proximity');
    expect($snoozed->quest_uuid)->toBe('test-uuid-123');
    expect($snoozed->payload_json)->toBe(['quest_title' => 'My Quest']);
});

test('snoozed event has status pending', function () {
    $user = User::factory()->create(['username' => 'tester']);
    $event = ReminderEvent::factory()->create(['user_id' => $user->id]);
    Sanctum::actingAs($user);

    $this->postJson("/api/v1/reminders/{$event->id}/snooze", ['duration' => '1h'])
        ->assertStatus(200);

    $snoozed = ReminderEvent::where('parent_event_id', $event->id)->first();
    expect($snoozed->status)->toBe('pending');
});

test('snooze returns 403 for event owned by another user', function () {
    $owner = User::factory()->create(['username' => 'owner']);
    $attacker = User::factory()->create(['username' => 'attacker']);
    $event = ReminderEvent::factory()->create(['user_id' => $owner->id]);
    Sanctum::actingAs($attacker);

    $this->postJson("/api/v1/reminders/{$event->id}/snooze", ['duration' => '1h'])
        ->assertStatus(403);
});

test('snooze returns 422 for invalid duration', function () {
    $user = User::factory()->create(['username' => 'tester']);
    $event = ReminderEvent::factory()->create(['user_id' => $user->id]);
    Sanctum::actingAs($user);

    $this->postJson("/api/v1/reminders/{$event->id}/snooze", ['duration' => '2days'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['duration']);
});

// ──────────────────────────────────────────────
// Snooze — competing event cancellation
// ──────────────────────────────────────────────

test('snooze cancels other pending events for the same quest', function () {
    $user = User::factory()->create(['username' => 'tester']);
    $event = ReminderEvent::factory()->create([
        'user_id'    => $user->id,
        'quest_uuid' => 'quest-abc',
    ]);
    $competing = ReminderEvent::factory()->create([
        'user_id'    => $user->id,
        'quest_uuid' => 'quest-abc',
        'status'     => 'pending',
    ]);
    Sanctum::actingAs($user);

    $this->postJson("/api/v1/reminders/{$event->id}/snooze", ['duration' => '1h'])
        ->assertStatus(200);

    expect($competing->fresh()->status)->toBe('cancelled');
});

test('snooze does not cancel events for different quests', function () {
    $user = User::factory()->create(['username' => 'tester']);
    $event = ReminderEvent::factory()->create([
        'user_id'    => $user->id,
        'quest_uuid' => 'quest-abc',
    ]);
    $other = ReminderEvent::factory()->create([
        'user_id'    => $user->id,
        'quest_uuid' => 'quest-xyz',
        'status'     => 'pending',
    ]);
    Sanctum::actingAs($user);

    $this->postJson("/api/v1/reminders/{$event->id}/snooze", ['duration' => '1h'])
        ->assertStatus(200);

    expect($other->fresh()->status)->toBe('pending');
});

// ──────────────────────────────────────────────
// Interaction logging
// ──────────────────────────────────────────────

test('logInteraction returns 200 and updates latest delivery log', function () {
    $user  = User::factory()->create(['username' => 'tester']);
    $event = ReminderEvent::factory()->delivered()->create(['user_id' => $user->id]);

    \App\Models\ReminderDeliveryLog::create([
        'reminder_event_id' => $event->id,
        'channel'           => 'fcm',
        'status'            => 'delivered',
        'token_count'       => 1,
        'success_count'     => 1,
        'failure_count'     => 0,
        'sent_at'           => now(),
    ]);
    Sanctum::actingAs($user);

    $this->postJson("/api/v1/reminders/{$event->id}/interaction", ['type' => 'tapped'])
        ->assertStatus(200)
        ->assertJsonPath('message', 'Interaction logged');

    $log = \App\Models\ReminderDeliveryLog::where('reminder_event_id', $event->id)->first();
    expect($log->interaction_type)->toBe('tapped');
    expect($log->interacted_at)->not->toBeNull();
});

test('logInteraction returns 403 for event owned by another user', function () {
    $owner   = User::factory()->create(['username' => 'owner']);
    $attacker = User::factory()->create(['username' => 'attacker']);
    $event   = ReminderEvent::factory()->delivered()->create(['user_id' => $owner->id]);
    Sanctum::actingAs($attacker);

    $this->postJson("/api/v1/reminders/{$event->id}/interaction", ['type' => 'dismissed'])
        ->assertStatus(403);
});

test('logInteraction returns 422 for invalid type', function () {
    $user  = User::factory()->create(['username' => 'tester']);
    $event = ReminderEvent::factory()->delivered()->create(['user_id' => $user->id]);
    Sanctum::actingAs($user);

    $this->postJson("/api/v1/reminders/{$event->id}/interaction", ['type' => 'ignored'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['type']);
});
