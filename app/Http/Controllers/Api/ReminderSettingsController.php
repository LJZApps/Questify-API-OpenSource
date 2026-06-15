<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\UserReminderSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReminderSettingsController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $settings = UserReminderSetting::query()->firstOrCreate(
            ['user_id' => $request->user()->id],
            ['quiet_hours_start' => 22, 'quiet_hours_end' => 7, 'briefing_hour' => 8]
        );

        return response()->json(['data' => $settings]);
    }

    public function update(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'quiet_hours_start'          => 'sometimes|integer|min:0|max:23',
            'quiet_hours_end'            => 'sometimes|integer|min:0|max:23',
            'briefing_hour'              => 'sometimes|integer|min:0|max:23',
            'timezone'                   => 'sometimes|timezone',
            'morning_briefing_enabled'   => 'sometimes|boolean',
            'deadline_proximity_enabled' => 'sometimes|boolean',
        ]);

        $settings = UserReminderSetting::query()->firstOrCreate(['user_id' => $request->user()->id]);

        $json = $settings->settings_json ?? [];

        foreach (['morning_briefing_enabled', 'deadline_proximity_enabled'] as $flag) {
            if (isset($payload[$flag])) {
                $json[$flag] = (bool) $payload[$flag];
                unset($payload[$flag]);
            }
        }

        $settings->settings_json = $json;

        $settings->fill($payload);
        $settings->save();

        return response()->json(['message' => 'Reminder settings updated', 'data' => $settings]);
    }
}
