<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SyncRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'categories' => 'array',
            'categories.*.uuid' => 'required|uuid',
            'categories.*.text' => 'required|string',
            'categories.*.updated_at' => 'nullable|date',
            'categories.*.deleted_at' => 'nullable|date',

            'quests' => 'array',
            'quests.*.uuid' => 'required|uuid',
            'quests.*.category_uuid' => 'nullable|uuid',
            'quests.*.title' => 'required|string',
            'quests.*.notes' => 'nullable|string',
            'quests.*.difficulty' => 'required|string',
            'quests.*.done' => 'boolean',
            'quests.*.updated_at' => 'nullable|date',
            'quests.*.deleted_at' => 'nullable|date',
            'quests.*.due_date' => 'nullable|date',

            'sub_quests' => 'array',
            'sub_quests.*.uuid' => 'required|uuid',
            'sub_quests.*.quest_uuid' => 'required|uuid',
            'sub_quests.*.text' => 'required|string',
            'sub_quests.*.is_done' => 'boolean',
            'sub_quests.*.order_index' => 'integer',
            'sub_quests.*.updated_at' => 'nullable|date',
            'sub_quests.*.deleted_at' => 'nullable|date',

            'player_stats' => 'nullable|array',
            'player_stats.level' => 'integer',
            'player_stats.xp' => 'integer',
            'player_stats.points' => 'integer',
            'player_stats.current_hp' => 'integer',
            'player_stats.max_hp' => 'integer',
            'player_stats.status' => 'string',
            'player_stats.status_expiry_timestamp' => 'nullable|integer',
            'player_stats.custom_tier_names' => 'nullable|array',
            'player_stats.custom_tier_names.*' => 'nullable|string|max:50',
            'player_stats.difficulty_emojis' => 'nullable|array',
            'player_stats.difficulty_emojis.*' => 'nullable|string|max:16',
            'player_stats.updated_at' => 'nullable|date',

            'action_log' => 'nullable|array',
            'action_log.*.type' => 'required|string|in:QUEST_COMPLETED',
            'action_log.*.quest_uuid' => 'required|uuid',
            'action_log.*.completed_at' => 'required|date',

            'last_sync_timestamp' => 'nullable|date',

            'categories.*.is_default' => 'nullable|boolean',
            'categories.*.order_index' => 'nullable|integer',
        ];
    }
}
