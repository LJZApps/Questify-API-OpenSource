<?php

namespace App\Handlers\Sync;

use App\Models\Quest;
use App\Models\SubQuest;
use App\Models\User;
use Carbon\Carbon;

class SubQuestSyncHandler implements SyncHandler
{
    protected array $syncedUuids = [];
    protected ?Carbon $lastItemTimestamp = null;

    public function getKey(): string
    {
        return 'sub_quests';
    }

    public function syncFromClient(User $user, array $data, Carbon $lastSync, Carbon $now, array &$sharedState): void
    {
        $questIdsToNormalize = [];

        foreach ($data['sub_quests'] ?? [] as $subData) {
            $clientUpdatedAt = !empty($subData['updated_at']) ? Carbon::parse($subData['updated_at']) : null;

            $existing = SubQuest::withTrashed()
                ->where('uuid', $subData['uuid'])
                ->first();

            if (!$existing || !$clientUpdatedAt || $clientUpdatedAt->greaterThanOrEqualTo($existing->updated_at)) {
                $quest = Quest::where('uuid', $subData['quest_uuid'])
                    ->where('user_id', $user->id)
                    ->first();
                if (!$quest) continue;

                $questIdsToNormalize[$quest->id] = $quest->id;

                $attributes = [
                    'quest_id' => $quest->id,
                    'text' => $subData['text'],
                    'is_done' => $subData['is_done'] ?? false,
                    'order_index' => $subData['order_index'] ?? 0,
                    'updated_at' => $now,
                    'deleted_at' => !empty($subData['deleted_at']) ? Carbon::parse($subData['deleted_at']) : null,
                ];

                $serverCorrectionApplied = false;

                // Sticky Delete Logic
                if ($existing && $existing->deleted_at && empty($attributes['deleted_at'])) {
                    $attributes['deleted_at'] = $existing->deleted_at;
                    // Ignore content updates for ghosts
                    $attributes['text'] = $existing->text;
                    $attributes['is_done'] = $existing->is_done;
                    $attributes['order_index'] = $existing->order_index;
                    $serverCorrectionApplied = true;
                }

                $savedSubQuest = SubQuest::withTrashed()->updateOrCreate(
                    ['uuid' => $subData['uuid']],
                    $attributes
                );

                if (!$serverCorrectionApplied) {
                    $this->syncedUuids[] = $subData['uuid'];

                    if ($existing && !$existing->is_done && ($subData['is_done'] ?? false)) {
                        $this->awardSubQuestReward($user, $quest, $now, $savedSubQuest);
                    }
                }
            } elseif ($clientUpdatedAt && $clientUpdatedAt->greaterThan($lastSync)) {
                $updates = [];
                $wasJustCompleted = false;
                if (($subData['is_done'] ?? false) && !$existing->is_done) {
                    $updates['is_done'] = true;
                    $wasJustCompleted = true;
                }
                if (!empty($subData['deleted_at']) && empty($existing->deleted_at)) {
                    $updates['deleted_at'] = Carbon::parse($subData['deleted_at']);
                    $questIdsToNormalize[$existing->quest_id] = $existing->quest_id;
                }

                if (!empty($updates)) {
                    $existing->update(array_merge($updates, ['updated_at' => $now]));
                    $this->syncedUuids[] = $subData['uuid'];

                    if ($wasJustCompleted) {
                        $this->awardSubQuestReward($user, $existing->quest, $now, $existing);
                    }
                }
            }
        }

        // Normalize Order Indices to fix "List Chaos"
        foreach ($questIdsToNormalize as $questId) {
            $subQuests = SubQuest::where('quest_id', $questId)
                ->whereNull('deleted_at')
                ->orderBy('order_index', 'asc')
                ->orderBy('updated_at', 'asc')
                ->get();

            foreach ($subQuests as $index => $subQuest) {
                if ($subQuest->order_index !== $index) {
                    $subQuest->update([
                        'order_index' => $index,
                        'updated_at' => $now
                    ]);

                    // Force sync back to client
                    $key = array_search($subQuest->uuid, $this->syncedUuids);
                    if ($key !== false) {
                        unset($this->syncedUuids[$key]);
                    }
                }
            }
        }
    }

    public function fetchFromServer(User $user, Carbon $lastSync, Carbon $now): array
    {
        $limit = 500;

        $serverSubQuests = SubQuest::withTrashed()
            ->whereHas('quest', function($query) use ($user) {
                $query->where('user_id', $user->id);
            })
            ->where('updated_at', '>', $lastSync)
            ->where('updated_at', '<=', $now)
            ->whereNotIn('uuid', $this->syncedUuids)
            ->orderBy('updated_at', 'asc')
            ->limit($limit + 1)
            ->get();

        if ($serverSubQuests->count() > $limit) {
            $serverSubQuests = $serverSubQuests->take($limit);
            $this->lastItemTimestamp = $serverSubQuests->last()->updated_at;
        } else {
            $this->lastItemTimestamp = $now;
        }

        return $serverSubQuests->map(fn($s) => [
            'uuid' => $s->uuid,
            'quest_uuid' => $s->quest->uuid,
            'text' => $s->text,
            'is_done' => (bool) $s->is_done,
            'order_index' => $s->order_index,
            'updated_at' => $s->updated_at->toIso8601String(),
            'deleted_at' => $s->deleted_at?->toIso8601String(),
        ])->toArray();
    }

    public function getLastItemTimestamp(): ?Carbon
    {
        return $this->lastItemTimestamp;
    }

    private function awardSubQuestReward(User $user, Quest $quest, Carbon $now, SubQuest $subQuest): void
    {
        if ($subQuest->rewarded_at !== null) {
            return;
        }

        $xp = match($quest->difficulty) {
            'EASY' => 15,
            'MEDIUM' => 20,
            'HARD' => 25,
            default => 15,
        };
        $pts = match($quest->difficulty) {
            'EASY' => 3,
            'MEDIUM' => 4,
            'HARD' => 5,
            default => 3,
        };

        $stats = $user->playerStats()->firstOrCreate(['user_id' => $user->id]);
        $stats->xp += $xp;
        $stats->points += $pts;

        $oldLevel = $stats->level;
        while ($stats->xp >= $this->xpForNextLevel($stats->level)) {
            $stats->xp -= $this->xpForNextLevel($stats->level);
            $stats->level++;
        }

        $stats->updated_at = $now;
        $stats->save();

        $subQuest->rewarded_at = $now;
        $subQuest->save();
    }

    private function xpForNextLevel(int $level): int
    {
        return 20 * $level + 80;
    }
}
