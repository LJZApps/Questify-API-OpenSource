<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ReminderDeliveryLog;
use App\Models\ReminderEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReminderEventController extends Controller
{
    public function snooze(Request $request, ReminderEvent $event): JsonResponse
    {
        abort_unless((int) $event->user_id === (int) $request->user()->id, 403);

        $payload = $request->validate([
            'duration' => 'required|in:15min,1h,3h,tomorrow',
        ]);

        $nextSchedule = match ($payload['duration']) {
            '15min' => now()->addMinutes(15),
            '1h' => now()->addHour(),
            '3h' => now()->addHours(3),
            default => now()->addDay()->setTime(9, 0),
        };

        $snoozed = ReminderEvent::query()->create([
            'user_id' => $event->user_id,
            'quest_id' => $event->quest_id,
            'quest_uuid' => $event->quest_uuid,
            'trigger_type' => $event->trigger_type,
            'score' => max(0.1, $event->score - 0.05),
            'scheduled_for' => $nextSchedule,
            'status' => 'pending',
            'parent_event_id' => $event->id,
            'dedupe_key' => 'snooze:'.$event->id.':'.$payload['duration'].':'.$nextSchedule->format('YmdHi'),
            'payload_json' => $event->payload_json,
        ]);

        // Cancel all other pending events for the same quest so escalation logic
        // doesn't fire during the snooze window
        if ($snoozed->quest_uuid) {
            ReminderEvent::query()
                ->where('user_id', $request->user()->id)
                ->where('quest_uuid', $snoozed->quest_uuid)
                ->where('status', 'pending')
                ->where('id', '!=', $snoozed->id)
                ->update(['status' => 'cancelled']);
        }

        return response()->json(['message' => 'Reminder snoozed', 'data' => $snoozed]);
    }

    public function logInteraction(Request $request, ReminderEvent $event): JsonResponse
    {
        abort_unless((int) $event->user_id === (int) $request->user()->id, 403);

        $payload = $request->validate(['type' => 'required|in:dismissed,tapped,completed']);

        ReminderDeliveryLog::query()
            ->where('reminder_event_id', $event->id)
            ->latest()
            ->first()
            ?->update(['interaction_type' => $payload['type'], 'interacted_at' => now()]);

        return response()->json(['message' => 'Interaction logged']);
    }
}
