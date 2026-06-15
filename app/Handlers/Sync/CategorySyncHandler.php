<?php

namespace App\Handlers\Sync;

use App\Models\QuestCategory;
use App\Models\User;
use Carbon\Carbon;

class CategorySyncHandler implements SyncHandler
{
    const MISC_CATEGORY_UUID = '00000000-0000-0000-0000-000000000001';
    const MIN_VERSION_FOR_MISC = 1400057;

    protected array $syncedUuids = [];
    protected ?Carbon $lastItemTimestamp = null;
    protected int $appVersionCode = 0;

    public function getKey(): string
    {
        return 'categories';
    }

    public function syncFromClient(User $user, array $data, Carbon $lastSync, Carbon $now, array &$sharedState): void
    {
        $this->appVersionCode = $sharedState['app_version_code'] ?? 0;

        // Ensure Misc category exists for clients that support it
        if ($this->appVersionCode >= self::MIN_VERSION_FOR_MISC) {
            $this->ensureMiscCategoryExists($user, $now);
        }

        foreach ($data['categories'] ?? [] as $catData) {
            $clientUpdatedAt = !empty($catData['updated_at']) ? Carbon::parse($catData['updated_at']) : null;

            $existing = QuestCategory::withTrashed()
                ->where('uuid', $catData['uuid'])
                ->where('user_id', $user->id)
                ->first();

            if (!$existing || !$clientUpdatedAt || $clientUpdatedAt->greaterThanOrEqualTo($existing->updated_at)) {
                $attributes = [
                    'text' => $catData['text'],
                    'updated_at' => $now,
                    'deleted_at' => !empty($catData['deleted_at']) ? Carbon::parse($catData['deleted_at']) : null,
                ];

                // Propagate is_default only from clients that support the Misc feature
                if ($this->appVersionCode >= self::MIN_VERSION_FOR_MISC && isset($catData['is_default'])) {
                    $attributes['is_default'] = (bool) $catData['is_default'];
                }

                if (array_key_exists('order_index', $catData)) {
                    $attributes['order_index'] = isset($catData['order_index']) ? (int) $catData['order_index'] : null;
                }

                $serverCorrectionApplied = false;

                // Protect default category from deletion
                if ($existing && $existing->is_default && !empty($attributes['deleted_at'])) {
                    $attributes['deleted_at'] = null;
                    $serverCorrectionApplied = true;
                }

                // Sticky Delete Logic (non-default categories only)
                if (!$serverCorrectionApplied && $existing && $existing->deleted_at && empty($attributes['deleted_at'])) {
                    $attributes['deleted_at'] = $existing->deleted_at;
                    // Ignore content updates for ghosts
                    $attributes['text'] = $existing->text;
                    $serverCorrectionApplied = true;
                }

                // Protect against bootstrap overwrite from newly installed devices:
                // if server already has a customized default category title, ignore "Misc" writebacks.
                if (
                    !$serverCorrectionApplied
                    && $existing
                    && $existing->uuid === self::MISC_CATEGORY_UUID
                    && $existing->is_default
                    && isset($attributes['text'])
                    && trim((string) $attributes['text']) === 'Misc'
                    && trim((string) $existing->text) !== 'Misc'
                ) {
                    $attributes['text'] = $existing->text;
                    $serverCorrectionApplied = true;
                }

                QuestCategory::withTrashed()->updateOrCreate(
                    ['uuid' => $catData['uuid'], 'user_id' => $user->id],
                    $attributes
                );

                if (!$serverCorrectionApplied) {
                    $this->syncedUuids[] = $catData['uuid'];
                }
            } elseif ($clientUpdatedAt && $clientUpdatedAt->greaterThan($lastSync)) {
                $updates = [];

                // Never allow deletion of default category via delta update either
                if (!empty($catData['deleted_at']) && empty($existing->deleted_at) && !$existing->is_default) {
                    $updates['deleted_at'] = Carbon::parse($catData['deleted_at']);
                }

                if (!empty($updates)) {
                    $existing->update(array_merge($updates, ['updated_at' => $now]));
                    $this->syncedUuids[] = $catData['uuid'];
                }
            }
        }
    }

    public function fetchFromServer(User $user, Carbon $lastSync, Carbon $now): array
    {
        $limit = 500;

        $serverCategories = QuestCategory::withTrashed()
            ->where('user_id', $user->id)
            ->where('updated_at', '>', $lastSync)
            ->where('updated_at', '<=', $now)
            ->whereNotIn('uuid', $this->syncedUuids)
            ->orderBy('updated_at', 'asc')
            ->limit($limit + 1)
            ->get();

        if ($serverCategories->count() > $limit) {
            $serverCategories = $serverCategories->take($limit);
            $this->lastItemTimestamp = $serverCategories->last()->updated_at;
        } else {
            $this->lastItemTimestamp = $now;
        }

        $supportsIsDefault = $this->appVersionCode >= self::MIN_VERSION_FOR_MISC;

        return $serverCategories->map(function ($c) use ($supportsIsDefault) {
            $entry = [
                'uuid' => $c->uuid,
                'text' => $c->text,
                'updated_at' => $c->updated_at->toIso8601String(),
                'deleted_at' => $c->deleted_at?->toIso8601String(),
                'order_index' => $c->order_index,
            ];

            if ($supportsIsDefault) {
                $entry['is_default'] = (bool) $c->is_default;
            }

            return $entry;
        })->toArray();
    }

    public function getLastItemTimestamp(): ?Carbon
    {
        return $this->lastItemTimestamp;
    }

    private function ensureMiscCategoryExists(User $user, Carbon $now): void
    {
        $misc = QuestCategory::withoutTrashed()
            ->where('uuid', self::MISC_CATEGORY_UUID)
            ->where('user_id', $user->id)
            ->first();

        if (!$misc) {
            QuestCategory::create([
                'uuid' => self::MISC_CATEGORY_UUID,
                'user_id' => $user->id,
                'text' => 'Misc',
                'is_default' => true,
                'updated_at' => $now,
                'created_at' => $now,
            ]);
        } elseif (!$misc->is_default) {
            // Repair: category existed before the is_default feature was rolled out
            $misc->update(['is_default' => true, 'updated_at' => $now]);
        }
    }
}
