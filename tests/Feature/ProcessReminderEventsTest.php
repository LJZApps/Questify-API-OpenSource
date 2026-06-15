<?php

use App\Models\FcmToken;
use App\Models\Quest;
use App\Models\ReminderEvent;
use App\Models\User;
use App\Models\UserReminderSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Messaging\MulticastSendReport;
use Laravel\Pennant\Feature;

// ─── Helpers ──────────────────────────────────────────────────────────────────

function mockFcm(int $expectedCalls = 1): Messaging
{
    $messaging = Mockery::mock(Messaging::class);
    $report    = MulticastSendReport::withItems([]);

    if ($expectedCalls > 0) {
        $messaging->shouldReceive('sendMulticast')
            ->times($expectedCalls)
            ->andReturn($report);
    } else {
        $messaging->shouldNotReceive('sendMulticast');
    }

    app()->instance(Messaging::class, $messaging);
    return $messaging;
}

function userWithFcmToken(): User
{
    $user = User::factory()->create();
    FcmToken::create(['user_id' => $user->id, 'token' => 'tok-' . uniqid()]);
    return $user;
}

function runReminders(User $user, array $extra = []): void
{
    Artisan::call('reminders:process', array_merge(['--user-id' => $user->id], $extra));
}

/** Creates a quest due in $minutes from now (Carbon::now() respects setTestNow). */
function questDueIn(User $user, int $minutes, array $attrs = []): Quest
{
    return Quest::factory()->create(array_merge([
        'user_id'  => $user->id,
        'due_date' => now()->addMinutes($minutes),
        'done'     => false,
    ], $attrs));
}

function quietSettings(User $user, array $attrs = []): UserReminderSetting
{
    return UserReminderSetting::updateOrCreate(
        ['user_id' => $user->id],
        array_merge([
            'quiet_hours_start' => 22,
            'quiet_hours_end'   => 7,
        ], $attrs)
    );
}

// Freeze time at 15:00 for every test so the morning-briefing window (06–10)
// never fires unexpectedly and interferes with deadline-focused assertions.
beforeEach(function () {
    Carbon::setTestNow(Carbon::today()->setTime(15, 0));
    Feature::define('new-notifications', fn () => true);
});

afterEach(function () {
    Carbon::setTestNow(null);
});

// ─── Multi-quest: every qualifying quest gets its own event ───────────────────

test('creates one event per qualifying quest', function () {
    $user = userWithFcmToken();
    questDueIn($user, 30);
    questDueIn($user, 45);

    mockFcm(2);
    runReminders($user);

    expect(ReminderEvent::where('user_id', $user->id)->where('status', 'delivered')->count())->toBe(2);
});

test('caps deadline events at 5 per run', function () {
    $user = userWithFcmToken();
    for ($i = 0; $i < 7; $i++) {
        questDueIn($user, 30 + $i);
    }

    mockFcm(5);
    runReminders($user);

    expect(ReminderEvent::where('user_id', $user->id)->where('status', 'delivered')->count())->toBe(5);
});

// ─── Deduplication ────────────────────────────────────────────────────────────

test('does not create duplicate events for the same quest within the same hour', function () {
    $user = userWithFcmToken();
    questDueIn($user, 30);

    mockFcm(1);
    runReminders($user); // creates + delivers

    mockFcm(0);
    runReminders($user); // dedupe key already exists – skipped

    expect(ReminderEvent::where('user_id', $user->id)->count())->toBe(1);
});

test('creates a new event for the same quest in the next hour', function () {
    $user = userWithFcmToken();
    // EASY difficulty so Phase 1e (advance reminder) does not fire for this quest.
    // Due in 120 min so it stays within window even after travelling +1 h.
    questDueIn($user, 120, ['difficulty' => 'EASY']);

    mockFcm(1);
    runReminders($user); // 15:00 → dedupe key ends with "15"

    Carbon::setTestNow(Carbon::today()->setTime(16, 0));

    mockFcm(1);
    runReminders($user); // 16:00 → dedupe key ends with "16" → new event

    expect(ReminderEvent::where('user_id', $user->id)->count())->toBe(2);
});

// ─── Filters: window, done, never_remind ──────────────────────────────────────

test('skips quests with no due date', function () {
    $user = userWithFcmToken();
    Quest::factory()->create(['user_id' => $user->id, 'due_date' => null, 'done' => false]);

    mockFcm(0);
    runReminders($user);

    expect(ReminderEvent::where('user_id', $user->id)->count())->toBe(0);
});

test('skips quests outside the 180-minute window', function () {
    $user = userWithFcmToken();
    questDueIn($user, 181);

    mockFcm(0);
    runReminders($user);

    expect(ReminderEvent::where('user_id', $user->id)->count())->toBe(0);
});

test('skips completed quests', function () {
    $user = userWithFcmToken();
    questDueIn($user, 30, ['done' => true]);

    mockFcm(0);
    runReminders($user);

    expect(ReminderEvent::where('user_id', $user->id)->count())->toBe(0);
});

test('skips quests with never_remind flag', function () {
    $user = userWithFcmToken();
    questDueIn($user, 30, ['never_remind' => true]);

    mockFcm(0);
    runReminders($user);

    expect(ReminderEvent::where('user_id', $user->id)->count())->toBe(0);
});

test('skips already overdue quests beyond all windows', function () {
    $user = userWithFcmToken();
    // 181 min overdue – beyond the 180-min escalation window, no notification at all
    Quest::factory()->create(['user_id' => $user->id, 'due_date' => now()->subMinutes(181), 'done' => false]);

    mockFcm(0);
    runReminders($user);

    expect(ReminderEvent::where('user_id', $user->id)->count())->toBe(0);
});

// ─── Quiet hours ──────────────────────────────────────────────────────────────

test('skips deadline events during quiet hours', function () {
    $user = userWithFcmToken();
    // 14:00–16:00 quiet window covers the frozen 15:00 test time
    quietSettings($user, ['quiet_hours_start' => 14, 'quiet_hours_end' => 16]);
    questDueIn($user, 30);

    mockFcm(0);
    runReminders($user);

    expect(ReminderEvent::where('user_id', $user->id)->count())->toBe(0);
});

test('sends notifications outside quiet hours', function () {
    $user = userWithFcmToken();
    // Quiet hours 23:00–01:00; current frozen time is 15:00 – outside window
    quietSettings($user, ['quiet_hours_start' => 23, 'quiet_hours_end' => 1]);
    questDueIn($user, 30);

    mockFcm(1);
    runReminders($user);

    expect(ReminderEvent::where('user_id', $user->id)->where('status', 'delivered')->count())->toBe(1);
});

// ─── Morning briefing ─────────────────────────────────────────────────────────

test('morning briefing fires once in the morning window', function () {
    $user = userWithFcmToken();
    Quest::factory()->create(['user_id' => $user->id, 'due_date' => now()->addDays(3), 'done' => false]);

    Carbon::setTestNow(Carbon::today()->setTime(8, 0));
    mockFcm(1);
    runReminders($user);

    expect(ReminderEvent::where('user_id', $user->id)->where('trigger_type', 'morning_briefing')->count())->toBe(1);
});

test('morning briefing does not fire twice on the same day', function () {
    $user = userWithFcmToken();
    Quest::factory()->create(['user_id' => $user->id, 'due_date' => now()->addDays(3), 'done' => false]);

    Carbon::setTestNow(Carbon::today()->setTime(8, 0));

    mockFcm(1);
    runReminders($user);

    ReminderEvent::where('user_id', $user->id)
        ->where('trigger_type', 'morning_briefing')
        ->update(['status' => 'delivered', 'delivered_at' => now()]);

    mockFcm(0);
    runReminders($user);

    expect(ReminderEvent::where('user_id', $user->id)->where('trigger_type', 'morning_briefing')->count())->toBe(1);
});

test('morning briefing fires at the configured briefing hour', function () {
    $user = userWithFcmToken();
    quietSettings($user, ['briefing_hour' => 9]);
    Quest::factory()->create(['user_id' => $user->id, 'due_date' => now()->addDays(3), 'done' => false]);

    Carbon::setTestNow(Carbon::today()->setTime(9, 0));
    mockFcm(1);
    runReminders($user);

    expect(ReminderEvent::where('user_id', $user->id)->where('trigger_type', 'morning_briefing')->count())->toBe(1);
});

test('morning briefing does not fire at the default hour when a custom hour is set', function () {
    $user = userWithFcmToken();
    quietSettings($user, ['briefing_hour' => 9]);
    Quest::factory()->create(['user_id' => $user->id, 'due_date' => now()->addDays(3), 'done' => false]);

    Carbon::setTestNow(Carbon::today()->setTime(8, 0));
    mockFcm(0);
    runReminders($user);

    expect(ReminderEvent::where('user_id', $user->id)->where('trigger_type', 'morning_briefing')->count())->toBe(0);
});

test('morning briefing does not fire outside morning window', function () {
    $user = userWithFcmToken();
    // Time is 15:00 from beforeEach – outside window
    Quest::factory()->create(['user_id' => $user->id, 'due_date' => now()->addDays(3), 'done' => false]);

    mockFcm(0);
    runReminders($user);

    expect(ReminderEvent::where('user_id', $user->id)->where('trigger_type', 'morning_briefing')->count())->toBe(0);
});

test('morning briefing does not fire when there are no open quests', function () {
    $user = userWithFcmToken();

    Carbon::setTestNow(Carbon::today()->setTime(8, 0));
    mockFcm(0);
    runReminders($user);

    expect(ReminderEvent::where('user_id', $user->id)->where('trigger_type', 'morning_briefing')->count())->toBe(0);
});

test('morning briefing includes open quest count in payload', function () {
    $user = userWithFcmToken();
    Quest::factory()->count(3)->create(['user_id' => $user->id, 'due_date' => now()->addDays(3), 'done' => false]);

    Carbon::setTestNow(Carbon::today()->setTime(8, 0));
    mockFcm(1);
    runReminders($user);

    $event = ReminderEvent::where('user_id', $user->id)->where('trigger_type', 'morning_briefing')->first();
    expect($event->payload_json['open_quests'])->toBe(3);
});

// ─── FCM delivery details ─────────────────────────────────────────────────────

test('marks event as skipped when user has no FCM tokens', function () {
    $user = User::factory()->create(); // no token
    questDueIn($user, 30);

    mockFcm(0);
    runReminders($user);

    expect(ReminderEvent::where('user_id', $user->id)->where('status', 'skipped')->count())->toBe(1);
});

test('sends correct FCM payload keys for deadline quest', function () {
    $user  = userWithFcmToken();
    $quest = questDueIn($user, 30, ['title' => 'My Test Quest', 'difficulty' => 'HARD']);

    $messaging = Mockery::mock(Messaging::class);
    $report    = MulticastSendReport::withItems([]);
    $messaging->shouldReceive('sendMulticast')
        ->once()
        ->withArgs(function ($message, $tokens) use ($quest) {
            $data = $message->jsonSerialize()['data'] ?? [];
            return $data['title_key'] === 'notif_deadline_title'
                && $data['body_key'] === 'notif_deadline_body'
                && $data['quest_title'] === $quest->title
                && isset($data['time_left_minutes'])
                && ctype_digit($data['time_left_minutes']);
        })
        ->andReturn($report);
    app()->instance(Messaging::class, $messaging);

    runReminders($user);
});

test('time_left_minutes is always sent as a whole-number string', function () {
    $user = userWithFcmToken();
    // 479 seconds = ~7.98 minutes → must be rounded to "8", never "7.98..."
    Quest::factory()->create([
        'user_id'  => $user->id,
        'due_date' => now()->addSeconds(479),
        'done'     => false,
    ]);

    $messaging = Mockery::mock(Messaging::class);
    $report    = MulticastSendReport::withItems([]);
    $messaging->shouldReceive('sendMulticast')
        ->once()
        ->withArgs(function ($message) {
            $minutes = $message->jsonSerialize()['data']['time_left_minutes'] ?? null;
            return is_string($minutes) && ctype_digit($minutes);
        })
        ->andReturn($report);
    app()->instance(Messaging::class, $messaging);

    runReminders($user);
});

// ─── Dry-run ──────────────────────────────────────────────────────────────────

test('dry-run does not create any events', function () {
    $user = userWithFcmToken();
    questDueIn($user, 30);

    mockFcm(0);
    runReminders($user, ['--dry-run' => true]);

    expect(ReminderEvent::where('user_id', $user->id)->count())->toBe(0);
});

// ─── Score / trigger type ─────────────────────────────────────────────────────

test('always_remind quest is classified as deadline_proximity', function () {
    $user = userWithFcmToken();
    questDueIn($user, 30, ['always_remind' => true]);

    mockFcm(1);
    runReminders($user);

    $event = ReminderEvent::where('user_id', $user->id)
        ->where('trigger_type', 'deadline_proximity')
        ->first();

    expect($event->trigger_type)->toBe('deadline_proximity');
});

test('hard difficulty quests score higher than easy ones at the same deadline', function () {
    $user = userWithFcmToken();
    questDueIn($user, 60, ['difficulty' => 'HARD']);
    questDueIn($user, 60, ['difficulty' => 'EASY']);

    mockFcm(2);
    runReminders($user);

    $events = ReminderEvent::where('user_id', $user->id)->orderByDesc('score')->get();
    expect($events->first()->score)->toBeGreaterThan($events->last()->score);
});

test('quests closer to deadline score higher than those further away', function () {
    $user = userWithFcmToken();
    questDueIn($user, 10,  ['difficulty' => 'EASY']); // very close
    questDueIn($user, 170, ['difficulty' => 'EASY']); // far away

    mockFcm(2);
    runReminders($user);

    $events = ReminderEvent::where('user_id', $user->id)->orderByDesc('score')->get();
    expect($events->first()->score)->toBeGreaterThan($events->last()->score);
});

// ─── quest_due trigger ────────────────────────────────────────────────────────

test('quest just becoming due is classified as quest_due', function () {
    $user = userWithFcmToken();
    Quest::factory()->create([
        'user_id'  => $user->id,
        'due_date' => now()->subMinutes(5), // 5 min overdue – within 15-min grace
        'done'     => false,
    ]);

    mockFcm(1);
    runReminders($user);

    expect(
        ReminderEvent::where('user_id', $user->id)
            ->where('trigger_type', 'quest_due')
            ->where('status', 'delivered')
            ->count()
    )->toBe(1);
});

test('quest_due is not sent for quests overdue more than 15 minutes', function () {
    $user = userWithFcmToken();
    // 16 min overdue: outside quest_due window but inside escalation window level 1
    Quest::factory()->create([
        'user_id'  => $user->id,
        'due_date' => now()->subMinutes(16),
        'done'     => false,
    ]);

    mockFcm(1); // escalation fires, quest_due does not
    runReminders($user);

    expect(ReminderEvent::where('user_id', $user->id)->where('trigger_type', 'quest_due')->count())->toBe(0);
    expect(ReminderEvent::where('user_id', $user->id)->where('trigger_type', 'quest_overdue_escalation')->count())->toBe(1);
});

test('quest_due event fires only once per day even when run multiple times', function () {
    $user = userWithFcmToken();
    Quest::factory()->create([
        'user_id'  => $user->id,
        'due_date' => now()->subMinutes(2),
        'done'     => false,
    ]);

    mockFcm(1);
    runReminders($user);

    mockFcm(0);
    runReminders($user); // dedupe key is per quest per day

    expect(ReminderEvent::where('user_id', $user->id)->where('trigger_type', 'quest_due')->count())->toBe(1);
});

test('quest_due sends correct FCM payload keys', function () {
    $user  = userWithFcmToken();
    $quest = Quest::factory()->create([
        'user_id'  => $user->id,
        'due_date' => now()->subMinutes(1),
        'done'     => false,
        'title'    => 'My Due Quest',
    ]);

    $messaging = Mockery::mock(Messaging::class);
    $report    = MulticastSendReport::withItems([]);
    $messaging->shouldReceive('sendMulticast')
        ->once()
        ->withArgs(function ($message) use ($quest) {
            $data = $message->jsonSerialize()['data'] ?? [];
            return $data['title_key'] === 'notif_due_title'
                && $data['body_key'] === 'notif_due_body'
                && $data['quest_title'] === $quest->title;
        })
        ->andReturn($report);
    app()->instance(Messaging::class, $messaging);

    runReminders($user);
});

// ─── Overdue escalation ───────────────────────────────────────────────────────

test('quest overdue 15–60 min triggers escalation level 1', function () {
    $user = userWithFcmToken();
    Quest::factory()->create([
        'user_id'  => $user->id,
        'due_date' => now()->subMinutes(30),
        'done'     => false,
    ]);

    mockFcm(1);
    runReminders($user);

    $event = ReminderEvent::where('user_id', $user->id)
        ->where('trigger_type', 'quest_overdue_escalation')
        ->where('status', 'delivered')
        ->first();

    expect($event)->not->toBeNull();
    expect($event->payload_json['escalation_level'])->toBe(1);
});

test('quest overdue 60–180 min triggers escalation level 2', function () {
    $user = userWithFcmToken();
    Quest::factory()->create([
        'user_id'  => $user->id,
        'due_date' => now()->subMinutes(90),
        'done'     => false,
    ]);

    mockFcm(1);
    runReminders($user);

    $event = ReminderEvent::where('user_id', $user->id)
        ->where('trigger_type', 'quest_overdue_escalation')
        ->where('status', 'delivered')
        ->first();

    expect($event)->not->toBeNull();
    expect($event->payload_json['escalation_level'])->toBe(2);
});

test('quest overdue more than 180 min skips escalation', function () {
    $user = userWithFcmToken();
    Quest::factory()->create([
        'user_id'  => $user->id,
        'due_date' => now()->subMinutes(181),
        'done'     => false,
    ]);

    mockFcm(0);
    runReminders($user);

    expect(ReminderEvent::where('user_id', $user->id)->where('trigger_type', 'quest_overdue_escalation')->count())->toBe(0);
});

test('escalation level 1 fires once per day despite multiple runs', function () {
    $user = userWithFcmToken();
    Quest::factory()->create([
        'user_id'  => $user->id,
        'due_date' => now()->subMinutes(30),
        'done'     => false,
    ]);

    mockFcm(1);
    runReminders($user);

    mockFcm(0);
    runReminders($user);

    expect(ReminderEvent::where('user_id', $user->id)
        ->where('trigger_type', 'quest_overdue_escalation')
        ->where('payload_json->escalation_level', 1)
        ->count()
    )->toBe(1);
});

test('both escalation levels can fire on the same quest on the same day', function () {
    $user = userWithFcmToken();
    Quest::factory()->create([
        'user_id'  => $user->id,
        'due_date' => now()->subMinutes(30),
        'done'     => false,
    ]);

    mockFcm(1);
    runReminders($user); // level 1 fires at -30 min

    // Move time forward so the quest is now 90 min overdue → level 2
    Carbon::setTestNow(Carbon::now()->addMinutes(60));

    mockFcm(1);
    runReminders($user); // level 2 fires

    expect(ReminderEvent::where('user_id', $user->id)->where('trigger_type', 'quest_overdue_escalation')->count())->toBe(2);
});

test('escalation level 1 sends notif_escalation keys', function () {
    $user  = userWithFcmToken();
    $quest = Quest::factory()->create([
        'user_id'  => $user->id,
        'due_date' => now()->subMinutes(30),
        'done'     => false,
        'title'    => 'Overdue Quest',
    ]);

    $messaging = Mockery::mock(Messaging::class);
    $report    = MulticastSendReport::withItems([]);
    $messaging->shouldReceive('sendMulticast')
        ->once()
        ->withArgs(function ($message) use ($quest) {
            $data = $message->jsonSerialize()['data'] ?? [];
            return $data['title_key'] === 'notif_escalation_title'
                && $data['body_key'] === 'notif_escalation_body'
                && $data['quest_title'] === $quest->title;
        })
        ->andReturn($report);
    app()->instance(Messaging::class, $messaging);

    runReminders($user);
});

test('escalation level 2 sends notif_escalation_final keys', function () {
    $user  = userWithFcmToken();
    $quest = Quest::factory()->create([
        'user_id'  => $user->id,
        'due_date' => now()->subMinutes(90),
        'done'     => false,
        'title'    => 'Very Overdue Quest',
    ]);

    $messaging = Mockery::mock(Messaging::class);
    $report    = MulticastSendReport::withItems([]);
    $messaging->shouldReceive('sendMulticast')
        ->once()
        ->withArgs(function ($message) use ($quest) {
            $data = $message->jsonSerialize()['data'] ?? [];
            return $data['title_key'] === 'notif_escalation_final_title'
                && $data['body_key'] === 'notif_escalation_final_body';
        })
        ->andReturn($report);
    app()->instance(Messaging::class, $messaging);

    runReminders($user);
});

test('completed quest does not trigger escalation', function () {
    $user = userWithFcmToken();
    Quest::factory()->create([
        'user_id'  => $user->id,
        'due_date' => now()->subMinutes(30),
        'done'     => true,
    ]);

    mockFcm(0);
    runReminders($user);

    expect(ReminderEvent::where('user_id', $user->id)->where('trigger_type', 'quest_overdue_escalation')->count())->toBe(0);
});
