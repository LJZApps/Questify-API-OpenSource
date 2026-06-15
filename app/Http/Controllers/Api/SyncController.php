<?php

namespace App\Http\Controllers\Api;

use App\Handlers\Sync\ActionLogSyncHandler;
use App\Handlers\Sync\CategorySyncHandler;
use App\Handlers\Sync\PlayerStatsSyncHandler;
use App\Handlers\Sync\QuestSyncHandler;
use App\Handlers\Sync\SubQuestSyncHandler;
use App\Http\Controllers\Controller;
use App\Http\Requests\SyncRequest;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class SyncController extends Controller
{
    public function sync(SyncRequest $request)
    {
        $user = $request->user();
        $data = $request->validated();

        $lastSync = !empty($data['last_sync_timestamp'])
            ? Carbon::parse($data['last_sync_timestamp'])
            : Carbon::createFromTimestamp(0);

        $requestTime = now(); // Das "echte" Jetzt für alle Queries

        // Wir merken uns das MINIMUM aller Handler-Timestamps für die Antwort
        $nextSyncTimestamp = $requestTime;
        $hasMoreData = false;

        $appVersionCode = $user->fcmTokens()->max('app_version_code') ?? 0;

        $sharedState = [
            'quests_marked_done' => [],
            'app_version_code' => $appVersionCode,
        ];

        $handlers = [
            new CategorySyncHandler(),
            new QuestSyncHandler(),     // Füllt sharedState
            new SubQuestSyncHandler(),
            new ActionLogSyncHandler(), // Liest sharedState
            new PlayerStatsSyncHandler(),
        ];

        $responsePayload = [];

        DB::transaction(function () use ($handlers, $user, $data, $lastSync, $requestTime, &$responsePayload, &$nextSyncTimestamp, &$hasMoreData, &$sharedState) {

            // --- PHASE 1: INGEST (Client -> Server) ---
            foreach ($handlers as $handler) {
                $handler->syncFromClient($user, $data, $lastSync, $requestTime, $sharedState);
            }

            // --- PHASE 2: FETCH (Server -> Client) ---
            foreach ($handlers as $handler) {
                // ActionLog liefert keine Daten zurück
                if ($handler->getKey() === 'action_log') {
                    continue;
                }

                $payload = $handler->fetchFromServer($user, $lastSync, $requestTime);
                $responsePayload[$handler->getKey()] = $payload;

                // Check Pagination
                if ($lastItemTime = $handler->getLastItemTimestamp()) {
                    // Wenn dieser Handler früher aufhören musste (Limit erreicht),
                    // müssen wir den globalen Zeitstempel für den Client zurücksetzen.
                    if ($lastItemTime->lessThan($nextSyncTimestamp)) {
                        $nextSyncTimestamp = $lastItemTime;
                        $hasMoreData = true;
                    }
                }
            }
        });

        return response()->json(array_merge($responsePayload, [
            'has_more_data' => $hasMoreData,
            'new_timestamp' => $nextSyncTimestamp->toIso8601String()
        ]));
    }
}
