<?php

namespace App\Console\Commands;

use App\Models\FcmToken;
use App\Models\User;
use Illuminate\Console\Command;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Messaging\AndroidConfig;
use Kreait\Firebase\Messaging\CloudMessage;

class TestNotifications extends Command
{
    protected $signature = 'notifications:test
        {--user-id=2 : User to send test notifications to}
        {--type=     : Send only a specific type (deadline_proximity|quest_due|escalation_1|escalation_2|morning_briefing)}';

    protected $description = 'Send one test FCM notification per trigger type to a user (bypasses dedup and quiet hours)';

    private const TYPES = [
        'deadline_proximity',
        'quest_due',
        'escalation_1',
        'escalation_2',
        'morning_briefing',
    ];

    public function handle(Messaging $messaging): int
    {
        $userId = (int) $this->option('user-id');
        $only   = $this->option('type');

        $user = User::query()->with('fcmTokens')->find($userId);

        if (!$user) {
            $this->error("User #{$userId} not found.");
            return self::FAILURE;
        }

        $tokens = $user->fcmTokens->pluck('token')->toArray();

        if (empty($tokens)) {
            $this->error("User #{$userId} has no FCM tokens.");
            return self::FAILURE;
        }

        $this->info("Sending test notifications to user #{$userId} ({$user->email}) — {$user->fcmTokens->count()} token(s).");
        $this->newLine();

        $types = $only ? [$only] : self::TYPES;

        foreach ($types as $type) {
            $payload = $this->payloadFor($type);

            if ($payload === null) {
                $this->warn("  Unknown type \"{$type}\" – skipped.");
                continue;
            }

            $this->line("<fg=cyan>──</> <fg=white>{$type}</>");
            foreach ($payload as $key => $value) {
                $this->line("   <fg=gray>{$key}</>: {$value}");
            }

            $message = CloudMessage::new()
                ->withData($payload)
                ->withAndroidConfig(AndroidConfig::fromArray(['priority' => 'high']));

            try {
                $report = $messaging->sendMulticast($message, $tokens);
                $this->line("   <fg=green>✓ Sent – {$report->successes()->count()} success, {$report->failures()->count()} failed.</>");
            } catch (\Throwable $e) {
                $this->line("   <fg=red>✗ Exception: {$e->getMessage()}</>");
            }

            $this->newLine();
        }

        return self::SUCCESS;
    }

    private function payloadFor(string $type): ?array
    {
        $base = [
            'quest_uuid'        => '00000000-test-0000-0000-000000000000',
            'quest_title'       => 'Test Quest',
            'event_id'          => '0',
            'time_left_minutes' => '0',
            'xp_loss'           => '0',
            'open_quests'       => '0',
        ];

        return match ($type) {
            'deadline_proximity' => array_merge($base, [
                'title_key'         => 'notif_deadline_title',
                'body_key'          => 'notif_deadline_body',
                'trigger_type'      => 'deadline_proximity',
                'time_left_minutes' => '42',
            ]),
            'quest_due' => array_merge($base, [
                'title_key'    => 'notif_due_title',
                'body_key'     => 'notif_due_body',
                'trigger_type' => 'quest_due',
            ]),
            'escalation_1' => array_merge($base, [
                'title_key'    => 'notif_escalation_title',
                'body_key'     => 'notif_escalation_body',
                'trigger_type' => 'quest_overdue_escalation',
                'xp_loss'      => '50',
            ]),
            'escalation_2' => array_merge($base, [
                'title_key'    => 'notif_escalation_final_title',
                'body_key'     => 'notif_escalation_final_body',
                'trigger_type' => 'quest_overdue_escalation',
                'xp_loss'      => '100',
            ]),
            'morning_briefing' => array_merge($base, [
                'title_key'    => 'notif_briefing_title',
                'body_key'     => 'notif_briefing_body',
                'trigger_type' => 'morning_briefing',
                'open_quests'  => '5',
            ]),
            default => null,
        };
    }
}
