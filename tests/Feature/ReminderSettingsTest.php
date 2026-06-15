<?php

use App\Models\User;
use App\Models\UserReminderSetting;
use Laravel\Sanctum\Sanctum;

test('unauthenticated request returns 401', function () {
    $this->getJson('/api/v1/reminder-settings')->assertStatus(401);
    $this->putJson('/api/v1/reminder-settings', [])->assertStatus(401);
});

test('get returns default settings when none exist', function () {
    $user = User::factory()->create(['username' => 'tester']);
    Sanctum::actingAs($user);

    $response = $this->getJson('/api/v1/reminder-settings');

    $response->assertStatus(200)
        ->assertJsonPath('data.quiet_hours_start', 22)
        ->assertJsonPath('data.quiet_hours_end', 7);
});

test('get returns existing settings', function () {
    $user = User::factory()->create(['username' => 'tester']);
    UserReminderSetting::factory()->create([
        'user_id' => $user->id,
        'quiet_hours_start' => 23,
        'quiet_hours_end' => 8,
    ]);
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/reminder-settings')
        ->assertStatus(200)
        ->assertJsonPath('data.quiet_hours_start', 23)
        ->assertJsonPath('data.quiet_hours_end', 8);
});

test('can update quiet hours', function () {
    $user = User::factory()->create(['username' => 'tester']);
    Sanctum::actingAs($user);

    $this->putJson('/api/v1/reminder-settings', ['quiet_hours_start' => 21, 'quiet_hours_end' => 6])
        ->assertStatus(200)
        ->assertJsonPath('data.quiet_hours_start', 21)
        ->assertJsonPath('data.quiet_hours_end', 6);
});

test('can update briefing hour', function () {
    $user = User::factory()->create(['username' => 'tester']);
    Sanctum::actingAs($user);

    $this->putJson('/api/v1/reminder-settings', ['briefing_hour' => 9])
        ->assertStatus(200)
        ->assertJsonPath('data.briefing_hour', 9);

    $this->assertDatabaseHas('user_reminder_settings', ['user_id' => $user->id, 'briefing_hour' => 9]);
});

test('briefing hour outside bounds returns 422', function () {
    $user = User::factory()->create(['username' => 'tester']);
    Sanctum::actingAs($user);

    $this->putJson('/api/v1/reminder-settings', ['briefing_hour' => 24])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['briefing_hour']);
});

test('can update timezone', function () {
    $user = User::factory()->create(['username' => 'tester']);
    Sanctum::actingAs($user);

    $this->putJson('/api/v1/reminder-settings', ['timezone' => 'America/New_York'])
        ->assertStatus(200)
        ->assertJsonPath('data.timezone', 'America/New_York');
});

test('boolean flags are stored in settings_json', function () {
    $user = User::factory()->create(['username' => 'tester']);
    Sanctum::actingAs($user);

    $this->putJson('/api/v1/reminder-settings', [
        'morning_briefing_enabled' => true,
        'deadline_proximity_enabled' => false,
    ])->assertStatus(200);

    $settings = UserReminderSetting::where('user_id', $user->id)->first();
    expect($settings->settings_json['morning_briefing_enabled'])->toBeTrue();
    expect($settings->settings_json['deadline_proximity_enabled'])->toBeFalse();
});

test('quiet hours outside bounds returns 422', function () {
    $user = User::factory()->create(['username' => 'tester']);
    Sanctum::actingAs($user);

    $this->putJson('/api/v1/reminder-settings', ['quiet_hours_start' => 24])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['quiet_hours_start']);
});

test('partial update leaves other fields unchanged', function () {
    $user = User::factory()->create(['username' => 'tester']);
    UserReminderSetting::factory()->create([
        'user_id' => $user->id,
        'quiet_hours_start' => 21,
        'quiet_hours_end' => 6,
        'timezone' => 'Europe/Berlin',
    ]);
    Sanctum::actingAs($user);

    $this->putJson('/api/v1/reminder-settings', ['quiet_hours_start' => 20])->assertStatus(200);

    $settings = UserReminderSetting::where('user_id', $user->id)->first();
    expect($settings->quiet_hours_start)->toBe(20);
    expect($settings->quiet_hours_end)->toBe(6);
    expect($settings->timezone)->toBe('Europe/Berlin');
});

test('invalid timezone returns 422', function () {
    $user = User::factory()->create(['username' => 'tester']);
    Sanctum::actingAs($user);

    $this->putJson('/api/v1/reminder-settings', ['timezone' => 'Not/ATimezone'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['timezone']);
});
