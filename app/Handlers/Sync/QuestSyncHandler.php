<?php

namespace App\Handlers\Sync;

use App\Models\Quest;
use App\Models\QuestCategory;
use App\Models\ReminderEvent;
use App\Models\User;
use Carbon\Carbon;

class QuestSyncHandler implements SyncHandler
{
    protected array $syncedUuids = [];
    protected ?Carbon $lastItemTimestamp = null;

    public function getKey(): string
    {
        return 'quests';
    }

    public function syncFromClient(User $user, array $data, Carbon $lastSync, Carbon $now, array &$sharedState): void
    {
        $categoryUuids = array_filter(array_column($data['quests'] ?? [], 'category_uuid'));
        $categoryMap = [];

        if (!empty($categoryUuids)) {
            $categoryMap = QuestCategory::whereIn('uuid', $categoryUuids)
                ->where('user_id', $user->id)
                ->pluck('id', 'uuid');
        }

        foreach ($data['quests'] ?? [] as $questData) {
            $clientUpdatedAt = !empty($questData['updated_at']) ? Carbon::parse($questData['updated_at']) : null;

            $existing = Quest::withTrashed()
                ->where('uuid', $questData['uuid'])
                ->where('user_id', $user->id)
                ->first();

            if (!$existing || !$clientUpdatedAt || $clientUpdatedAt->greaterThanOrEqualTo($existing->updated_at)) {
                $wasPreviouslyDone = $existing?->done ?? false;
                $isNowDone = $questData['done'] ?? false;

                $categoryId = null;
                if (!empty($questData['category_uuid'])) {
                    $categoryId = $categoryMap[$questData['category_uuid']] ?? null;
                }

                $attributes = [
                    'category_id' => $categoryId,
                    'title' => $questData['title'],
                    'notes' => $questData['notes'] ?? null,
                    'difficulty' => $questData['difficulty'],
                    'done' => $isNowDone,
                    'updated_at' => $now,
                    'deleted_at' => !empty($questData['deleted_at']) ? Carbon::parse($questData['deleted_at']) : null,
                    'due_date' => !empty($questData['due_date']) ? Carbon::parse($questData['due_date']) : null,
                ];

                $serverCorrectionApplied = false;

                // Sticky Done Logic: If server says done, client cannot undo it via sync
                if ($existing && $existing->done && !$attributes['done']) {
                    $attributes['done'] = true;
                    $serverCorrectionApplied = true;
                }

                // Sticky Delete Logic: If server says deleted, client cannot revive it via sync
                if ($existing && $existing->deleted_at && empty($attributes['deleted_at'])) {
                    $attributes['deleted_at'] = $existing->deleted_at;
                    // Ignore content updates for ghosts
                    $attributes['category_id'] = $existing->category_id;
                    $attributes['title'] = $existing->title;
                    $attributes['notes'] = $existing->notes;
                    $attributes['difficulty'] = $existing->difficulty;
                    $attributes['done'] = $existing->done;
                    $attributes['due_date'] = $existing->due_date;
                    $serverCorrectionApplied = true;
                }

                Quest::withTrashed()->updateOrCreate(
                    ['uuid' => $questData['uuid'], 'user_id' => $user->id],
                    $attributes
                );

                // Check again if it is effectively done now (could be forced by sticky logic)
                $isEffectivelyDone = $attributes['done'];

                if (!$wasPreviouslyDone && $isEffectivelyDone) {
                    $sharedState['quests_marked_done'][] = $questData['uuid'];
                }

                // Dirty Echo: Only ignore if we blindly accepted client's version.
                // If we corrected it, we MUST echo it back so client updates their state.
                if (!$serverCorrectionApplied) {
                    $this->syncedUuids[] = $questData['uuid'];
                }
            } elseif ($clientUpdatedAt->greaterThan($lastSync)) {
                $updates = [];

                // Sticky Done Logic for Conflict Merge
                // If client wants to set done=false, but server is done=true -> ignore client done
                // If client wants to set done=true, and server is done=false -> update server
                if ($questData['done'] && !$existing->done) {
                    $updates['done'] = true;
                    $sharedState['quests_marked_done'][] = $questData['uuid'];
                } elseif ($existing->done && !($questData['done'] ?? false)) {
                     // Client sends done=false, server is done=true.
                     // We do NOT update 'done' to false.
                     // We implicitly keep server's true.
                }

                if (!empty($questData['deleted_at']) && empty($existing->deleted_at)) {
                    $updates['deleted_at'] = Carbon::parse($questData['deleted_at']);
                }

                if (!empty($updates)) {
                    $existing->update(array_merge($updates, ['updated_at' => $now]));
                    $this->syncedUuids[] = $questData['uuid'];
                }
            }
        }

        $markedDone = $sharedState['quests_marked_done'] ?? [];
        if (!empty($markedDone)) {
            ReminderEvent::where('user_id', $user->id)
                ->whereIn('quest_uuid', $markedDone)
                ->where('status', 'pending')
                ->update(['status' => 'cancelled']);
        }
    }

    public function fetchFromServer(User $user, Carbon $lastSync, Carbon $now): array
    {
        $limit = 500;

        $serverQuests = Quest::withTrashed()
            ->with('category')
            ->where('user_id', $user->id)
            ->where('updated_at', '>', $lastSync)
            ->where('updated_at', '<=', $now)
            ->whereNotIn('uuid', $this->syncedUuids)
            ->orderBy('updated_at', 'asc')
            ->limit($limit + 1)
            ->get();

        if ($serverQuests->count() > $limit) {
            $serverQuests = $serverQuests->take($limit);
            $this->lastItemTimestamp = $serverQuests->last()->updated_at;
        } else {
            $this->lastItemTimestamp = $now;
        }

        return $serverQuests->map(fn($q) => [
            'uuid' => $q->uuid,
            'category_uuid' => $q->category?->uuid,
            'title' => $q->title,
            'notes' => $q->notes,
            'difficulty' => $q->difficulty,
            'done' => (bool) $q->done,
            'updated_at' => $q->updated_at->toIso8601String(),
            'deleted_at' => $q->deleted_at?->toIso8601String(),
            'due_date' => $q->due_date?->toIso8601String(),
        ])->toArray();
    }

    public function getLastItemTimestamp(): ?Carbon
    {
        return $this->lastItemTimestamp;
    }
}
