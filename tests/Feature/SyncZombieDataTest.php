<?php

use App\Models\User;
use App\Models\Quest;
use Laravel\Sanctum\Sanctum;
use Illuminate\Support\Carbon;

test('server wins when its data is newer than client offline change (zombie data fix)', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    // 1. Ursprünglicher Stand (10:00)
    $startTime = Carbon::parse('2026-01-18 10:00:00');
    $quest = Quest::factory()->create([
        'user_id' => $user->id,
        'title' => 'Original Titel',
        'updated_at' => $startTime,
    ]);

    // 2. Handy (Online) ändert Titel um 11:00 zu "Milch kaufen"
    $handyChangeTime = Carbon::parse('2026-01-18 11:00:00');
    $quest->update([
        'title' => 'Milch kaufen',
        'updated_at' => $handyChangeTime,
    ]);

    // 3. Tablet (Offline) hatte Titel um 10:30 zu "Brot kaufen" geändert
    // Tablet synct um 12:00 mit last_sync_timestamp 10:00
    $tabletChangeTime = Carbon::parse('2026-01-18 10:30:00');
    $lastSyncTimestamp = Carbon::parse('2026-01-18 10:00:00');

    $payload = [
        'quests' => [
            [
                'uuid' => $quest->uuid,
                'title' => 'Brot kaufen',
                'difficulty' => $quest->difficulty,
                'done' => $quest->done,
                'updated_at' => $tabletChangeTime->toIso8601String(),
            ]
        ],
        'last_sync_timestamp' => $lastSyncTimestamp->toIso8601String(),
    ];

    $response = $this->postJson('/api/v1/sync', $payload);

    $response->assertStatus(200);

    // Verifikation: Server-Stand ("Milch kaufen") MUSS gewinnen, da 11:00 > 10:30
    $quest->refresh();
    expect($quest->title)->toBe('Milch kaufen');
    expect($quest->title)->not->toBe('Brot kaufen');
});
