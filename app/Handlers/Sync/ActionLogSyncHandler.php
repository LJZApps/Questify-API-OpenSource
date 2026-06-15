<?php

namespace App\Handlers\Sync;

use App\Models\Quest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class ActionLogSyncHandler implements SyncHandler
{
    public function getKey(): string
    {
        return 'action_log';
    }

    public function syncFromClient(User $user, array $data, Carbon $lastSync, Carbon $now, array &$sharedState): void
    {
        $actions = $data['action_log'] ?? [];
        if (count($actions) > 100) {
            Log::warning("User {$user->id} sent too many sync actions: " . count($actions));
            $actions = array_slice($actions, 0, 100);
        }

        $questUuids = array_column($actions, 'quest_uuid');
        $quests = Quest::withTrashed()
            ->whereIn('uuid', $questUuids)
            ->where('user_id', $user->id)
            ->get()
            ->keyBy('uuid');

        $completedInThisRequest = [];
        $questsMarkedDoneInThisRequest = $sharedState['quests_marked_done'] ?? [];

        foreach ($actions as $action) {
            if ($action['type'] === 'QUEST_COMPLETED') {
                $completedAt = Carbon::parse($action['completed_at']);
                if ($completedAt->isAfter($now->copy()->addMinute())) {
                    continue;
                }

                $quest = $quests->get($action['quest_uuid']);

                $isEligible = false;
                if ($quest && !in_array($quest->uuid, $completedInThisRequest)) {
                    if (!$quest->done || in_array($quest->uuid, $questsMarkedDoneInThisRequest)) {
                        $isEligible = true;
                    }
                }

                if ($isEligible) {
                    $completedInThisRequest[] = $quest->uuid;

                    if (!$quest->done) {
                        $quest->update(['done' => true, 'updated_at' => $now]);
                    }

                    $xpToAdd = match($quest->difficulty) {
                        'EASY' => 15,
                        'MEDIUM' => 20,
                        'HARD' => 25,
                        default => 15
                    };
                    $pointsToAdd = match($quest->difficulty) {
                        'EASY' => 3,
                        'MEDIUM' => 4,
                        'HARD' => 5,
                        default => 3
                    };

                    $subQuests = $quest->subQuests()->whereNull('deleted_at')->get();
                    if ($subQuests->isNotEmpty() && $subQuests->every(fn($sq) => (bool) $sq->is_done)) {
                        $xpToAdd *= 2;
                        $pointsToAdd *= 2;
                    }

                    $stats = $user->playerStats()->firstOrCreate(['user_id' => $user->id]);
                    $stats->xp += $xpToAdd;
                    $stats->points += $pointsToAdd;

                    $oldLevel = $stats->level;
                    while ($stats->xp >= $this->xpForNextLevel($stats->level)) {
                        $stats->xp -= $this->xpForNextLevel($stats->level);
                        $stats->level++;
                    }
                    $stats->updated_at = $now;
                    $stats->save();
                }
            }
        }
    }

    private function xpForNextLevel(int $level): int
    {
        return 20 * $level + 80;
    }

    public function fetchFromServer(User $user, Carbon $lastSync, Carbon $now): mixed
    {
        return null;
    }

    public function getLastItemTimestamp(): ?Carbon
    {
        return null;
    }
}
