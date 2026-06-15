<?php

use App\Models\User;
use App\Models\QuestCategory;
use Illuminate\Support\Str;
use Carbon\Carbon;
use Laravel\Sanctum\Sanctum;

test('it does not miss updates from same second', function () {
    $user = User::factory()->create();
    // Fixiere die Zeit auf eine volle Sekunde ohne Mikrosekunden, um das Problem zu provozieren
    $now = Carbon::parse('2026-01-16 10:00:00');
    Carbon::setTestNow($now);

    // Eine Kategorie, die bereits existiert
    $otherCategory = QuestCategory::factory()->create([
        'user_id' => $user->id,
        'text' => 'Other Category',
        'updated_at' => $now->copy()->subMinutes(10)
    ]);

    $lastSync = $now->copy()->subMinutes(5);

    // Wir simulieren eine Änderung an einer ANDEREN Ressource in exakt der gleichen Sekunde
    // Wir müssen die DB direkt updaten, da Eloquent timestamps automatisch setzt
    $otherCategory->text = 'Updated by someone else';
    $otherCategory->updated_at = $now;
    $otherCategory->save();

    Sanctum::actingAs($user);

    $payload = [
        'categories' => [
            [
                'uuid' => (string) Str::uuid7(),
                'text' => 'New Category from Sync',
                'updated_at' => $now->toIso8601String(),
            ]
        ],
        'last_sync_timestamp' => $lastSync->toIso8601String(),
    ];

    $response = $this->postJson('/api/v1/sync', $payload);

    // Das Problem: 'Updated by someone else' wird fehlen, weil where('updated_at', '<', $now)
    // das Datum 2026-01-16 10:00:00 ausschließt, wenn $now auch 2026-01-16 10:00:00 ist.
    $response->assertStatus(200);

    $found = false;
    foreach ($response->json('categories') as $cat) {
        if ($cat['text'] === 'Updated by someone else') {
            $found = true;
            break;
        }
    }

    expect($found)->toBeTrue();

    Carbon::setTestNow(); // Reset
});

test('it does not return echoes of just synced items', function () {
    $user = User::factory()->create();
    $now = Carbon::parse('2026-01-16 10:00:00');
    Carbon::setTestNow($now);

    $categoryUuid = (string) Str::uuid7();

    Sanctum::actingAs($user);

    $payload = [
        'categories' => [
            [
                'uuid' => $categoryUuid,
                'text' => 'New Category',
                'updated_at' => $now->toIso8601String(),
            ]
        ],
        'last_sync_timestamp' => $now->copy()->subMinutes(5)->toIso8601String(),
    ];

    $response = $this->postJson('/api/v1/sync', $payload);

    $response->assertStatus(200);

    // Die Kategorie mit $categoryUuid sollte NICHT in der Antwort sein
    $echoFound = false;
    foreach ($response->json('categories') as $cat) {
        if ($cat['uuid'] === $categoryUuid) {
            $echoFound = true;
            break;
        }
    }

    expect($echoFound)->toBeFalse();

    Carbon::setTestNow(); // Reset
});
