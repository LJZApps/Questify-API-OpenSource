<?php

use App\Models\QuestCategory;
use App\Models\User;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;

test('misc bootstrap title from a new device does not overwrite customized server default category', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $existing = QuestCategory::factory()->create([
        'user_id' => $user->id,
        'uuid' => '00000000-0000-0000-0000-000000000001',
        'text' => 'Sonstiges',
        'is_default' => true,
        'updated_at' => now()->subHours(2),
    ]);

    $payload = [
        'categories' => [
            [
                'uuid' => $existing->uuid,
                'text' => 'Misc',
                'is_default' => true,
                'updated_at' => Carbon::now()->toIso8601String(),
            ],
        ],
        'last_sync_timestamp' => now()->subDay()->toIso8601String(),
    ];

    $response = $this->postJson('/api/v1/sync', $payload);
    $response->assertStatus(200);

    $existing->refresh();
    expect($existing->text)->toBe('Sonstiges')
        ->and($existing->is_default)->toBeTrue();
});

