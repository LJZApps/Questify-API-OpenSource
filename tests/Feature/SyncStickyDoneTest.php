<?php

use App\Models\User;
use App\Models\Quest;
use Laravel\Sanctum\Sanctum;
use Illuminate\Support\Carbon;

test('sync enforces sticky done logic (zombie quest prevention)', function () {
    // 1. Setup: Quest auf dem Server ist ERLEDIGT (Done)
    $user = User::factory()->create();
    $quest = Quest::factory()->create([
        'user_id' => $user->id,
        'title' => 'Original Title',
        'done' => true, // Server Status
        'updated_at' => now()->subMinutes(10),
    ]);

    Sanctum::actingAs($user);

    // 2. Szenario: Client war offline oder langsam.
    // Er hat den Titel geändert, weiß aber nicht, dass die Quest schon erledigt ist.
    // Client sendet: done = false (weil er es so sieht), neuer Titel, neuerer Timestamp
    $payload = [
        'quests' => [
            [
                'uuid' => $quest->uuid,
                'title' => 'Updated Title by Client', // Soll übernommen werden
                'done' => false, // Soll IGNORIERT werden (Sticky True)
                'difficulty' => 'EASY',
                'updated_at' => now()->subMinutes(5)->toIso8601String(), // Neuer als Server
            ]
        ],
        'last_sync_timestamp' => now()->subMinutes(20)->toIso8601String(),
    ];

    // 3. Sync ausführen
    $response = $this->postJson('/api/v1/sync', $payload);

    $response->assertStatus(200);

    // 4. Verifikation
    $quest->refresh();

    // Titel sollte aktualisiert sein
    expect($quest->title)->toBe('Updated Title by Client');

    // WICHTIG: Done muss TRUE bleiben! (Sticky True)
    // Wenn dieser Test fehlschlägt, ist die Quest wieder "lebendig" geworden (false).
    expect($quest->done)->toBeTrue();
});
