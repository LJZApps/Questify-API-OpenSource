<?php

namespace App\Handlers\Sync;

use App\Models\User;
use Carbon\Carbon;

class PlayerStatsSyncHandler implements SyncHandler
{
    public function getKey(): string
    {
        return 'player_stats';
    }

    public function syncFromClient(User $user, array $data, Carbon $lastSync, Carbon $now, array &$sharedState): void
    {
        if (!empty($data['player_stats'])) {
            $statsData = $data['player_stats'];
            $clientUpdatedAt = !empty($statsData['updated_at']) ? Carbon::parse($statsData['updated_at']) : null;

            if (isset($statsData['updated_at'])) unset($statsData['updated_at']);
            if (isset($statsData['level'])) unset($statsData['level']);
            if (isset($statsData['xp'])) unset($statsData['xp']);
            if (isset($statsData['points'])) unset($statsData['points']);

            // custom_tier_names and difficulty_emojis are client-authoritative: accept as-is, never strip

            $existingStats = $user->playerStats;

            if (!$existingStats || !$clientUpdatedAt || $clientUpdatedAt->greaterThanOrEqualTo($existingStats->updated_at)) {
                $user->playerStats()->updateOrCreate(
                    ['user_id' => $user->id],
                    array_merge($statsData, ['updated_at' => $now])
                );
            }
        }
    }

    public function fetchFromServer(User $user, Carbon $lastSync, Carbon $now): mixed
    {
        $serverPlayerStats = null;
        $stats = $user->playerStats()->first();

        if ($stats && $stats->updated_at->gt($lastSync) && $stats->updated_at->lte($now)) {
            $serverPlayerStats = $stats;
        }

        if (!$serverPlayerStats) {
            return null;
        }

        return [
            'level' => $serverPlayerStats->level,
            'xp' => $serverPlayerStats->xp,
            'points' => $serverPlayerStats->points,
            'current_hp' => $serverPlayerStats->current_hp,
            'max_hp' => $serverPlayerStats->max_hp,
            'status' => $serverPlayerStats->status,
            'status_expiry_timestamp' => $serverPlayerStats->status_expiry_timestamp,
            'custom_tier_names' => $serverPlayerStats->custom_tier_names ?: null,
            'difficulty_emojis' => $serverPlayerStats->difficulty_emojis ?: null,
            'updated_at' => $serverPlayerStats->updated_at->toIso8601String(),
        ];
    }

    public function getLastItemTimestamp(): ?Carbon
    {
        return null;
    }
}
