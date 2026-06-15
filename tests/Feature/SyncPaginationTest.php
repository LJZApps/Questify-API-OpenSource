<?php

use App\Models\User;
use App\Models\Quest;
use Laravel\Sanctum\Sanctum;
use Illuminate\Support\Carbon;

test('sync supports pagination with has_more_data flag', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    // Erstelle 600 Quests mit unterschiedlichen Zeitstempeln nach last_sync
    $lastSyncTime = now()->subMinutes(20);
    for ($i = 0; $i < 600; $i++) {
        Quest::factory()->create([
            'user_id' => $user->id,
            'updated_at' => (clone $lastSyncTime)->addSeconds($i + 1),
        ]);
    }

    $payload = [
        'last_sync_timestamp' => $lastSyncTime->toIso8601String(),
    ];

    $response = $this->postJson('/api/v1/sync', $payload);

    $response->assertStatus(200);
    $response->assertJsonCount(500, 'quests');
    $response->assertJsonPath('has_more_data', true);

    // Zweiter Sync mit neuem Timestamp
    $newTimestamp = $response->json('new_timestamp');
    $payload2 = [
        'last_sync_timestamp' => $newTimestamp,
    ];

    $response2 = $this->postJson('/api/v1/sync', $payload2);
    $response2->assertStatus(200);
    // Sollte die restlichen 100 Quests liefern
    $response2->assertJsonCount(100, 'quests');
    $response2->assertJsonPath('has_more_data', false);
});
