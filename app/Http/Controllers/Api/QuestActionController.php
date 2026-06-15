<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Quest;
use App\Models\ReminderEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QuestActionController extends Controller
{
    public function complete(Request $request, string $questUuid): JsonResponse
    {
        $quest = Quest::where('uuid', $questUuid)
            ->where('user_id', $request->user()->id)
            ->first();

        abort_unless($quest !== null, 404);
        abort_if($quest->done, 409, 'Quest is already completed.');

        $quest->update(['done' => true, 'updated_at' => now()]);

        ReminderEvent::where('user_id', $request->user()->id)
            ->where('quest_uuid', $questUuid)
            ->where('status', 'pending')
            ->update(['status' => 'cancelled']);

        return response()->json(['message' => 'Quest completed']);
    }
}
