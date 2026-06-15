<?php

namespace App\Console\Commands;

use App\Models\FcmToken;
use App\Models\Quest;
use App\Models\ReminderDeliveryLog;
use App\Models\ReminderEvent;
use App\Models\User;
use App\Models\UserReminderSetting;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Kreait\Firebase\Contract\Messaging;
use Laravel\Pennant\Feature;
use Kreait\Firebase\Messaging\AndroidConfig;
use Kreait\Firebase\Messaging\CloudMessage;

class ProcessReminderEvents extends Command
{
    protected $signature = 'reminders:process
        {--dry-run : Simulate without writing to DB or sending FCM}
        {--user-id= : Process only this user ID (defaults to all users)}';

    protected $description = 'Generate and send intelligent reminder events';

    private const MAX_DEADLINE_EVENTS_PER_RUN = 5;

    public function handle(Messaging $messaging): int
    {
        $dryRun        = (bool) $this->option('dry-run');
        $specificUserId = $this->option('user-id') ? (int) $this->option('user-id') : null;

        if ($dryRun) {
            $this->warn('DRY-RUN mode – nothing will be sent or written to the database.');
            $this->newLine();
        }

        $users = $specificUserId
            ? User::query()->where('id', $specificUserId)->get()
            : User::query()->get();

        foreach ($users as $user) {
            if (!Feature::for($user)->active('new-notifications')) {
                $this->line("<fg=yellow>⏸ new-notifications flag is off for user #{$user->id} – skipping.</>");
                continue;
            }

            $this->generateDeadlineEvents($user->id, $dryRun);
            $this->generateEscalationEvents($user->id, $dryRun);
            $this->generateAdvanceReminderEvents($user->id, $dryRun);
            $this->generateAbandonedQuestEvents($user->id, $dryRun);
            $this->generateBriefingEvent($user->id, $dryRun);
            $this->sendPending($messaging, $user->id, $dryRun);
        }

        return self::SUCCESS;
    }

    // ─── Phase 1a: Deadline candidates ─────────────────────────────────────────

    private function generateDeadlineEvents(int $userId, bool $dryRun): void
    {
        $now = now();
        $this->line("<fg=cyan>── PHASE 1a: Deadline candidates</> ({$now->toDateTimeString()})");

        $user = User::query()->with(['playerStats', 'quests'])->find($userId);
        if (!$user) {
            $this->line("  <fg=red>User #{$userId} not found.</>");
            $this->newLine();
            return;
        }

        $this->line("  User #{$user->id} ({$user->email})");

        $settings = $this->settingsForUser($user);
        $userNow  = $this->userNow($settings);

        if ($this->isInQuietHours($settings, $userNow)) {
            $this->line("  <fg=yellow>⏸ Quiet hours ({$settings->quiet_hours_start}:00–{$settings->quiet_hours_end}:00) – skipping deadline alerts.</>");
            $this->newLine();
            return;
        }

        $openQuests = $user->quests
            ->where('done', false)
            ->whereNull('deleted_at')
            ->filter(fn (Quest $q) => !$q->never_remind);

        $this->line("  Open quests eligible for reminders: {$openQuests->count()}");

        $candidates = collect();

        foreach ($openQuests as $quest) {
            if (!$quest->due_date) {
                $this->line("    <fg=gray>· [{$quest->id}] \"{$quest->title}\" – no due date, skipped</>");
                continue;
            }

            $minutesLeft = (int) round($now->diffInMinutes($quest->due_date, false));

            // Window: -15 min (just became due) up to +180 min (3 h ahead)
            if ($minutesLeft < -15 || $minutesLeft > 180) {
                $label = $minutesLeft < -15 ? "overdue by " . abs($minutesLeft) . " min (> 15 min grace)" : "{$minutesLeft} min left (> 3 h window)";
                $this->line("    <fg=gray>· [{$quest->id}] \"{$quest->title}\" – {$label}, out of window</>");
                continue;
            }

            $isDue             = $minutesLeft <= 0;
            $deadlineProximity = $isDue ? 1.0 : max(0, 1 - ($minutesLeft / 180));
            $impact            = $quest->always_remind ? 1.0 : $this->impactByDifficulty((string) $quest->difficulty);
            $streak            = $this->streakRelevance($user, $quest, max(0, $minutesLeft));
            $score             = ($deadlineProximity * 0.4) + ($impact * 0.3) + ($streak * 0.2);
            $triggerType       = $isDue ? 'quest_due' : 'deadline_proximity';

            $this->line(sprintf(
                "    <fg=green>✓</> [%d] \"%s\" | %d min left | type=%s | score=%.3f (proximity=%.2f impact=%.2f streak=%.2f)",
                $quest->id, $quest->title, $minutesLeft, $triggerType, $score,
                $deadlineProximity, $impact, $streak
            ));

            $candidates->push([
                'trigger_type' => $triggerType,
                'score'        => round($score, 3),
                'quest'        => $quest,
                'payload'      => [
                    'time_left_minutes' => max(0, $minutesLeft),
                    'streak_days'       => (int) optional($user->playerStats)->level,
                    'xp_loss'           => max(25, min(1000, (int) floor((max(1, $minutesLeft) / 10) * 15))),
                ],
            ]);
        }

        if ($candidates->isEmpty()) {
            $this->line("  <fg=yellow>→ No deadline candidates found.</>");
            $this->newLine();
            return;
        }

        $json            = $settings->settings_json ?? [];
        $deadlineEnabled = (bool) ($json['deadline_proximity_enabled'] ?? true);

        $candidates = $candidates->filter(function (array $c) use ($deadlineEnabled): bool {
            return match ($c['trigger_type']) {
                'deadline_proximity', 'quest_due' => $deadlineEnabled,
                default                           => true,
            };
        });

        if ($candidates->isEmpty()) {
            $this->line("  <fg=yellow>→ All candidates filtered by user preferences.</>");
            $this->newLine();
            return;
        }

        $top = $candidates->sortByDesc('score')->take(self::MAX_DEADLINE_EVENTS_PER_RUN);
        $this->line("  Scheduling top {$top->count()} of {$candidates->count()} candidate(s) (cap: " . self::MAX_DEADLINE_EVENTS_PER_RUN . ")");

        foreach ($top as $candidate) {
            $quest     = $candidate['quest'];
            $dedupeKey = $this->dedupeKey($candidate['trigger_type'], $quest->uuid, $userNow);
            $this->line("  → [{$quest->id}] \"{$quest->title}\" | dedupe: <fg=gray>{$dedupeKey}</>");

            if ($dryRun) {
                $exists = ReminderEvent::query()->where('user_id', $user->id)->where('dedupe_key', $dedupeKey)->exists();
                $this->line('    <fg=yellow>[DRY-RUN]</> Would ' . ($exists ? '<fg=gray>skip (already exists)</>' : '<fg=green>create</>'));
                continue;
            }

            $event = ReminderEvent::query()->firstOrCreate(
                ['user_id' => $user->id, 'dedupe_key' => $dedupeKey],
                [
                    'quest_id'      => $quest->id,
                    'quest_uuid'    => $quest->uuid,
                    'trigger_type'  => $candidate['trigger_type'],
                    'score'         => $candidate['score'],
                    'scheduled_for' => $now,
                    'status'        => 'pending',
                    'payload_json'  => $candidate['payload'],
                ]
            );

            $this->line($event->wasRecentlyCreated
                ? "    <fg=green>✓ ReminderEvent #{$event->id} created (pending).</>"
                : "    <fg=gray>· Already exists (dedupe), skipped.</>"
            );
        }

        $this->newLine();
    }

    // ─── Phase 1b: Overdue escalation ────────────────────────────────────────

    private function generateEscalationEvents(int $userId, bool $dryRun): void
    {
        $now = now();
        $this->line('<fg=cyan>── PHASE 1b: Overdue escalation</>');

        $user = User::query()->with(['playerStats', 'quests'])->find($userId);
        if (!$user) {
            $this->newLine();
            return;
        }

        $settings = $this->settingsForUser($user);
        $userNow  = $this->userNow($settings);

        if ($this->isInQuietHours($settings, $userNow)) {
            $this->line("  <fg=yellow>⏸ Quiet hours – skipping escalation.</>");
            $this->newLine();
            return;
        }

        $jsonEsc = $settings->settings_json ?? [];
        if (!(bool) ($jsonEsc['deadline_proximity_enabled'] ?? true)) {
            $this->line("  <fg=gray>Deadline warnings disabled by user – skipping escalation.</>");
            $this->newLine();
            return;
        }

        $overdueQuests = $user->quests
            ->where('done', false)
            ->whereNull('deleted_at')
            ->filter(fn (Quest $q) => !$q->never_remind && $q->due_date !== null);

        $found = 0;

        foreach ($overdueQuests as $quest) {
            // Negative = overdue; positive = still in future (not our concern here)
            $minutesOverdue = (int) round($now->diffInMinutes($quest->due_date, false)) * -1;

            // Level 1: 15–60 min overdue | Level 2: 60–180 min overdue
            if ($minutesOverdue < 15 || $minutesOverdue > 180) {
                continue;
            }

            $level     = $minutesOverdue <= 60 ? 1 : 2;
            $dedupeKey = "quest_overdue_escalation:{$level}:{$quest->uuid}:{$userNow->format('Y-m-d')}";

            $this->line(sprintf(
                "  <fg=green>✓</> [%d] \"%s\" | %d min overdue | escalation level %d | dedupe: <fg=gray>%s</>",
                $quest->id, $quest->title, $minutesOverdue, $level, $dedupeKey
            ));

            if ($dryRun) {
                $exists = ReminderEvent::query()->where('user_id', $userId)->where('dedupe_key', $dedupeKey)->exists();
                $this->line('    <fg=yellow>[DRY-RUN]</> Would ' . ($exists ? '<fg=gray>skip (already exists)</>' : '<fg=green>create</>'));
                $found++;
                continue;
            }

            $event = ReminderEvent::query()->firstOrCreate(
                ['user_id' => $userId, 'dedupe_key' => $dedupeKey],
                [
                    'quest_id'      => $quest->id,
                    'quest_uuid'    => $quest->uuid,
                    'trigger_type'  => 'quest_overdue_escalation',
                    'score'         => 1.0 + ($level * 0.1), // escalation outscores everything
                    'scheduled_for' => $now,
                    'status'        => 'pending',
                    'payload_json'  => [
                        'escalation_level'   => $level,
                        'minutes_overdue'    => $minutesOverdue,
                        'xp_loss'            => max(25, min(1000, (int) floor(($minutesOverdue / 10) * 15))),
                    ],
                ]
            );

            $this->line($event->wasRecentlyCreated
                ? "    <fg=green>✓ Escalation event #{$event->id} created (level {$level}, pending).</>"
                : "    <fg=gray>· Already exists (dedupe), skipped.</>"
            );

            $found++;
        }

        if ($found === 0) {
            $this->line('  <fg=gray>No overdue quests in escalation window.</>');
        }

        $this->newLine();
    }

    // ─── Phase 1c: Morning briefing ───────────────────────────────────────────

    private function generateBriefingEvent(int $userId, bool $dryRun): void
    {
        $now = now();
        $this->line('<fg=cyan>── PHASE 1c: Morning briefing</>');

        $user = User::query()->with(['quests'])->find($userId);
        if (!$user) {
            $this->newLine();
            return;
        }

        $settings = $this->settingsForUser($user);
        $userNow  = $this->userNow($settings);

        $json = $settings->settings_json ?? [];
        if (!(bool) ($json['morning_briefing_enabled'] ?? true)) {
            $this->line("  <fg=gray>Morning briefing disabled by user – skipping.</>");
            $this->newLine();
            return;
        }

        if (!$this->isBriefingWindow($userNow, $settings)) {
            $this->line("  <fg=gray>Not in briefing hour ({$settings->briefing_hour}:00) – skipping.</>");
            $this->newLine();
            return;
        }

        if ($this->isInQuietHours($settings, $userNow)) {
            $this->line("  <fg=yellow>⏸ Quiet hours active – skipping briefing.</>");
            $this->newLine();
            return;
        }

        if ($this->isFrequencyLimitReached($userId, 'morning_briefing', $userNow)) {
            $this->line("  <fg=yellow>⏸ Already sent today – skipping briefing.</>");
            $this->newLine();
            return;
        }

        $openQuests = $user->quests
            ->where('done', false)
            ->whereNull('deleted_at')
            ->filter(fn (Quest $q) => !$q->never_remind);

        if ($openQuests->isEmpty()) {
            $this->line("  <fg=gray>No open quests – nothing to brief.</>");
            $this->newLine();
            return;
        }

        $dedupeKey = $this->dedupeKey('morning_briefing', null, $userNow);
        $this->line("  {$openQuests->count()} open quest(s) | dedupe: <fg=gray>{$dedupeKey}</>");

        if ($dryRun) {
            $exists = ReminderEvent::query()->where('user_id', $userId)->where('dedupe_key', $dedupeKey)->exists();
            $this->line('  <fg=yellow>[DRY-RUN]</> Would ' . ($exists ? '<fg=gray>skip (already exists)</>' : '<fg=green>create</>'));
            $this->newLine();
            return;
        }

        $event = ReminderEvent::query()->firstOrCreate(
            ['user_id' => $userId, 'dedupe_key' => $dedupeKey],
            [
                'quest_id'      => $openQuests->sortBy('due_date')->first()?->id,
                'quest_uuid'    => $openQuests->sortBy('due_date')->first()?->uuid,
                'trigger_type'  => 'morning_briefing',
                'score'         => 0.51,
                'scheduled_for' => $now,
                'status'        => 'pending',
                'payload_json'  => [
                    'open_quests'  => $openQuests->count(),
                    'quest_titles' => $openQuests
                        ->sortByDesc(fn($q) => match(strtoupper((string) $q->difficulty)) { 'HARD' => 3, 'MEDIUM' => 2, default => 1 })
                        ->take(3)
                        ->pluck('title')
                        ->values()
                        ->toArray(),
                ],
            ]
        );

        $this->line($event->wasRecentlyCreated
            ? "  <fg=green>✓ Briefing event #{$event->id} created (pending).</>"
            : "  <fg=gray>· Already exists (dedupe), skipped.</>"
        );

        $this->newLine();
    }

    // ─── Phase 1e: Advance reminder (day before / 2h before) ─────────────────

    private function generateAdvanceReminderEvents(int $userId, bool $dryRun): void
    {
        $now = now();
        $this->line('<fg=cyan>── PHASE 1e: Advance reminders</>');

        $user = User::query()->with(['quests'])->find($userId);
        if (!$user) {
            $this->newLine();
            return;
        }

        $settings = $this->settingsForUser($user);
        $userNow  = $this->userNow($settings);

        if ($this->isInQuietHours($settings, $userNow)) {
            $this->line("  <fg=yellow>⏸ Quiet hours – skipping advance reminders.</>");
            $this->newLine();
            return;
        }

        $json = $settings->settings_json ?? [];
        if (!(bool) ($json['deadline_proximity_enabled'] ?? true)) {
            $this->line("  <fg=gray>Deadline warnings disabled by user – skipping advance reminders.</>");
            $this->newLine();
            return;
        }

        $openQuests = $user->quests
            ->where('done', false)
            ->whereNull('deleted_at')
            ->filter(fn (Quest $q) => !$q->never_remind && $q->due_date !== null);

        $created = 0;

        foreach ($openQuests as $quest) {
            $minutesLeft = (int) round($now->diffInMinutes($quest->due_date, false));
            $difficulty  = strtoupper((string) $quest->difficulty);

            $inWindow = match ($difficulty) {
                'HARD'   => $minutesLeft >= 23 * 60 && $minutesLeft <= 25 * 60,
                'MEDIUM' => $minutesLeft >= 105 && $minutesLeft <= 135,
                default  => false,
            };

            if (!$inWindow) {
                continue;
            }

            $score     = $difficulty === 'HARD' ? 0.65 : 0.55;
            $dedupeKey = "deadline_advance:{$difficulty}:{$quest->uuid}:{$userNow->format('Y-m-d')}";

            $this->line(sprintf(
                "  <fg=green>✓</> [%d] \"%s\" | %d min left | difficulty=%s | dedupe: <fg=gray>%s</>",
                $quest->id, $quest->title, $minutesLeft, $difficulty, $dedupeKey
            ));

            if ($dryRun) {
                $exists = ReminderEvent::query()->where('user_id', $userId)->where('dedupe_key', $dedupeKey)->exists();
                $this->line('    <fg=yellow>[DRY-RUN]</> Would ' . ($exists ? '<fg=gray>skip (already exists)</>' : '<fg=green>create</>'));
                $created++;
                continue;
            }

            $event = ReminderEvent::query()->firstOrCreate(
                ['user_id' => $userId, 'dedupe_key' => $dedupeKey],
                [
                    'quest_id'      => $quest->id,
                    'quest_uuid'    => $quest->uuid,
                    'trigger_type'  => 'deadline_advance',
                    'score'         => $score,
                    'scheduled_for' => $now,
                    'status'        => 'pending',
                    'payload_json'  => [
                        'hours_left'  => (int) ceil($minutesLeft / 60),
                        'difficulty'  => $difficulty,
                        'quest_title' => $quest->title,
                    ],
                ]
            );

            $this->line($event->wasRecentlyCreated
                ? "    <fg=green>✓ Advance event #{$event->id} created (pending).</>"
                : "    <fg=gray>· Already exists (dedupe), skipped.</>"
            );

            $created++;

            if ($created >= self::MAX_DEADLINE_EVENTS_PER_RUN) {
                break;
            }
        }

        if ($created === 0) {
            $this->line('  <fg=gray>No quests in advance reminder window.</>');
        }

        $this->newLine();
    }

    // ─── Phase 1f: Abandoned quest (≥ 24h overdue) ───────────────────────────

    private function generateAbandonedQuestEvents(int $userId, bool $dryRun): void
    {
        $now = now();
        $this->line('<fg=cyan>── PHASE 1f: Abandoned quests</>');

        $user = User::query()->with(['quests'])->find($userId);
        if (!$user) {
            $this->newLine();
            return;
        }

        $settings = $this->settingsForUser($user);
        $userNow  = $this->userNow($settings);

        if ($this->isInQuietHours($settings, $userNow)) {
            $this->line("  <fg=yellow>⏸ Quiet hours – skipping abandoned quest reminders.</>");
            $this->newLine();
            return;
        }

        $json = $settings->settings_json ?? [];
        if (!(bool) ($json['deadline_proximity_enabled'] ?? true)) {
            $this->line("  <fg=gray>Deadline warnings disabled by user – skipping abandoned quests.</>");
            $this->newLine();
            return;
        }

        $overdueQuests = $user->quests
            ->where('done', false)
            ->whereNull('deleted_at')
            ->filter(fn (Quest $q) => !$q->never_remind && $q->due_date !== null);

        $created = 0;

        foreach ($overdueQuests as $quest) {
            $minutesOverdue = (int) round($now->diffInMinutes($quest->due_date, false)) * -1;

            if ($minutesOverdue < 24 * 60) {
                continue;
            }

            // Max 3 abandoned notifications per quest total
            $alreadySent = ReminderEvent::query()
                ->where('user_id', $userId)
                ->where('quest_uuid', $quest->uuid)
                ->where('trigger_type', 'quest_abandoned')
                ->whereIn('status', ['delivered', 'cancelled', 'pending'])
                ->count();

            if ($alreadySent >= 3) {
                $this->line("    <fg=gray>· [{$quest->id}] \"{$quest->title}\" – max 3 abandoned notifications reached, skipped</>");
                continue;
            }

            $dedupeKey = "quest_abandoned:{$quest->uuid}:{$userNow->format('Y-m-d')}";

            $this->line(sprintf(
                "  <fg=green>✓</> [%d] \"%s\" | %d min overdue | sent=%d | dedupe: <fg=gray>%s</>",
                $quest->id, $quest->title, $minutesOverdue, $alreadySent, $dedupeKey
            ));

            if ($dryRun) {
                $exists = ReminderEvent::query()->where('user_id', $userId)->where('dedupe_key', $dedupeKey)->exists();
                $this->line('    <fg=yellow>[DRY-RUN]</> Would ' . ($exists ? '<fg=gray>skip (already exists)</>' : '<fg=green>create</>'));
                $created++;
                continue;
            }

            $event = ReminderEvent::query()->firstOrCreate(
                ['user_id' => $userId, 'dedupe_key' => $dedupeKey],
                [
                    'quest_id'      => $quest->id,
                    'quest_uuid'    => $quest->uuid,
                    'trigger_type'  => 'quest_abandoned',
                    'score'         => 0.7,
                    'scheduled_for' => $now,
                    'status'        => 'pending',
                    'payload_json'  => [
                        'days_overdue' => (int) ceil($minutesOverdue / 1440),
                        'quest_title'  => $quest->title,
                    ],
                ]
            );

            $this->line($event->wasRecentlyCreated
                ? "    <fg=green>✓ Abandoned event #{$event->id} created (pending).</>"
                : "    <fg=gray>· Already exists (dedupe), skipped.</>"
            );

            $created++;
        }

        if ($created === 0) {
            $this->line('  <fg=gray>No abandoned quests found.</>');
        }

        $this->newLine();
    }

    // ─── Phase 2: Send pending ────────────────────────────────────────────────

    private function sendPending(Messaging $messaging, int $userId, bool $dryRun): void
    {
        $this->line('<fg=cyan>── PHASE 2: Send pending events</>');

        $user = User::query()->find($userId);
        if (!$user) {
            $this->newLine();
            return;
        }
        $settings = $this->settingsForUser($user);

        $events = ReminderEvent::query()
            ->with(['user.fcmTokens', 'quest'])
            ->where('user_id', $userId)
            ->where('status', 'pending')
            ->where('scheduled_for', '<=', now())
            ->orderByDesc('score')
            ->limit(200)
            ->get();

        $this->line("  Pending events to send: {$events->count()}");
        $this->newLine();

        if ($events->isEmpty()) {
            $this->line('  <fg=gray>Nothing to send.</>');
            $this->newLine();
            return;
        }

        foreach ($events as $event) {
            $questLabel = $event->quest?->title ?? '(no quest)';
            $this->line("  Event #{$event->id} | type={$event->trigger_type} | score={$event->score} | quest=\"{$questLabel}\"");

            // Skip snoozed events where the quest has since been completed
            if ($event->parent_event_id && $event->quest_id) {
                $quest = Quest::find($event->quest_id);
                if ($quest && $quest->done) {
                    $this->line("  <fg=yellow>⏭ Quest already done – skipping snoozed event.</>");
                    if (!$dryRun) {
                        $event->update(['status' => 'skipped']);
                    }
                    $this->newLine();
                    continue;
                }
            }

            $tokens = $event->user->fcmTokens->pluck('token')->toArray();
            $this->line("  FCM tokens: " . count($tokens));

            if (empty($tokens)) {
                $this->line("  <fg=red>✗ No FCM tokens – skipping.</>");
                if (!$dryRun) {
                    $event->update(['status' => 'skipped']);
                    $this->logDelivery($event, 'skipped', 0, 0, 0, 'No FCM tokens');
                }
                $this->newLine();
                continue;
            }

            $questTitles = data_get($event->payload_json, 'quest_titles', []);

            $payload = [
                'title_key'         => $this->titleKeyForEvent($event),
                'body_key'          => $this->bodyKeyForEvent($event),
                'quest_uuid'        => (string) $event->quest_uuid,
                'quest_title'       => (string) optional($event->quest)->title,
                'event_id'          => (string) $event->id,
                'trigger_type'      => $event->trigger_type,
                'time_left_minutes' => (string) (int) round((float) data_get($event->payload_json, 'time_left_minutes', 0)),
                'xp_loss'           => (string) (int) data_get($event->payload_json, 'xp_loss', 0),
                'open_quests'       => (string) (int) data_get($event->payload_json, 'open_quests', 0),
                'completed_quests'  => (string) (int) data_get($event->payload_json, 'completed_quests', 0),
                'new_level'         => (string) (int) data_get($event->payload_json, 'new_level', 0),
                'hours_left'        => (string) (int) data_get($event->payload_json, 'hours_left', 0),
                'days_overdue'      => (string) (int) data_get($event->payload_json, 'days_overdue', 0),
                'quest_titles'      => implode('|', $questTitles),
            ];

            $this->line('  FCM payload:');
            foreach ($payload as $key => $value) {
                $this->line("    <fg=gray>{$key}</>: {$value}");
            }

            if ($dryRun) {
                $this->line("  <fg=yellow>[DRY-RUN]</> Would send multicast to " . count($tokens) . " token(s).");
                $this->newLine();
                continue;
            }

            $message = CloudMessage::new()
                ->withData($payload)
                ->withAndroidConfig(AndroidConfig::fromArray(['priority' => 'high']));

            try {
                $report        = $messaging->sendMulticast($message, $tokens);
                $invalidTokens = array_merge($report->invalidTokens(), $report->unknownTokens());

                if (!empty($invalidTokens)) {
                    FcmToken::whereIn('token', $invalidTokens)->delete();
                    $this->line("  <fg=yellow>⚠ Removed " . count($invalidTokens) . " invalid token(s).</>");
                }

                $event->update(['status' => 'delivered', 'delivered_at' => now()]);
                $this->logDelivery($event, 'delivered', count($tokens), $report->successes()->count(), $report->failures()->count(), null);
                $this->line("  <fg=green>✓ Sent – {$report->successes()->count()} success, {$report->failures()->count()} failed.</>");
            } catch (\Throwable $e) {
                $event->update(['status' => 'failed']);
                $this->logDelivery($event, 'failed', count($tokens), 0, count($tokens), $e->getMessage());
                $this->line("  <fg=red>✗ Exception: {$e->getMessage()}</>");
            }

            $this->newLine();
        }

    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    private function dedupeKey(string $triggerType, ?string $questUuid, Carbon $now): string
    {
        return match ($triggerType) {
            'morning_briefing' => "morning_briefing:{$now->format('Y-m-d')}",
            'quest_due'        => "quest_due:{$questUuid}:{$now->format('Y-m-d')}",
            default            => "{$triggerType}:{$questUuid}:{$now->format('Y-m-d-H')}",
        };
    }

    private function isFrequencyLimitReached(int $userId, string $triggerType, Carbon $now): bool
    {
        return match ($triggerType) {
            'morning_briefing' => ReminderEvent::query()
                ->where('user_id', $userId)
                ->where('trigger_type', 'morning_briefing')
                ->where('status', 'delivered')
                ->whereDate('delivered_at', $now->toDateString())
                ->exists(),
            default => false,
        };
    }

    private function settingsForUser(User $user): UserReminderSetting
    {
        return UserReminderSetting::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['quiet_hours_start' => 22, 'quiet_hours_end' => 7]
        );
    }

    private function userNow(UserReminderSetting $settings): Carbon
    {
        return now()->setTimezone($settings->timezone ?? 'UTC');
    }

    private function isBriefingWindow(Carbon $now, UserReminderSetting $settings): bool
    {
        return (int) $now->format('G') === (int) ($settings->briefing_hour ?? 8);
    }

    private function isInQuietHours(UserReminderSetting $settings, Carbon $now): bool
    {
        $hour  = (int) $now->format('G');
        $start = $settings->quiet_hours_start;
        $end   = $settings->quiet_hours_end;

        return $start > $end
            ? ($hour >= $start || $hour < $end)
            : ($hour >= $start && $hour < $end);
    }

    private function impactByDifficulty(string $difficulty): float
    {
        return match (strtoupper($difficulty)) {
            'HARD'   => 1.0,
            'MEDIUM' => 0.7,
            default  => 0.4,
        };
    }

    private function streakRelevance(User $user, Quest $quest, int $minutesLeft): float
    {
        if ($quest->always_remind && $minutesLeft <= 180) {
            return 1.0;
        }
        return $minutesLeft <= 120 ? 0.7 : 0.2;
    }

    private function titleKeyForEvent(ReminderEvent $event): string
    {
        if ($event->trigger_type === 'quest_overdue_escalation') {
            $level = (int) data_get($event->payload_json, 'escalation_level', 1);
            return $level >= 2 ? 'notif_escalation_final_title' : 'notif_escalation_title';
        }

        return match ($event->trigger_type) {
            'quest_due'        => 'notif_due_title',
            'morning_briefing' => 'notif_briefing_title',
            'deadline_advance' => 'notif_advance_title',
            'quest_abandoned'  => 'notif_abandoned_title',
            default            => 'notif_deadline_title',
        };
    }

    private function bodyKeyForEvent(ReminderEvent $event): string
    {
        if ($event->trigger_type === 'quest_overdue_escalation') {
            $level = (int) data_get($event->payload_json, 'escalation_level', 1);
            return $level >= 2 ? 'notif_escalation_final_body' : 'notif_escalation_body';
        }

        return match ($event->trigger_type) {
            'quest_due'        => 'notif_due_body',
            'morning_briefing' => 'notif_briefing_body',
            'deadline_advance' => 'notif_advance_body',
            'quest_abandoned'  => 'notif_abandoned_body',
            default            => 'notif_deadline_body',
        };
    }

    private function logDelivery(ReminderEvent $event, string $status, int $tokenCount, int $successCount, int $failureCount, ?string $error): void
    {
        ReminderDeliveryLog::query()->create([
            'reminder_event_id' => $event->id,
            'channel'           => 'fcm',
            'status'            => $status,
            'token_count'       => $tokenCount,
            'success_count'     => $successCount,
            'failure_count'     => $failureCount,
            'error_message'     => $error,
            'sent_at'           => now(),
        ]);
    }
}
