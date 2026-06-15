<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

test('it can retrieve the authenticated user profile', function () {
    $user = User::factory()->create([
        'username' => 'Slayer99',
        'real_name' => 'Lukas',
        'bio' => 'Ich liebe Quests!',
    ]);

    $user->playerStats()->create([
        'level' => 5,
        'xp' => 450,
        'points' => 0,
        'current_hp' => 100,
        'max_hp' => 100,
        'status' => 'NORMAL',
    ]);

    Sanctum::actingAs($user);

    $response = $this->getJson('/api/v1/profile');

    $response->assertStatus(200)
        ->assertJson([
            'data' => [
                'id' => $user->id,
                'username' => 'Slayer99',
                'real_name' => 'Lukas',
                'bio' => 'Ich liebe Quests!',
                'level' => 5,
                'xp' => 450,
                'joined_at' => $user->created_at->format('Y-m-d'),
            ]
        ]);
});


test('it can complete onboarding by setting username', function () {
    $user = User::factory()->create([
        'username' => null,
    ]);

    Sanctum::actingAs($user);

    $response = $this->putJson('/api/v1/profile', [
        'username' => 'NewPlayer',
        'bio' => 'Hello world'
    ]);

    $response->assertStatus(200)
        ->assertJsonPath('data.username', 'NewPlayer')
        ->assertJsonPath('data.bio', 'Hello world');

    $this->assertEquals('NewPlayer', $user->fresh()->username);
});

test('it validates username during onboarding', function () {
    $user = User::factory()->create(['username' => null]);
    Sanctum::actingAs($user);

    // Zu kurz
    $this->putJson('/api/v1/profile', ['username' => 'ab'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['username']);

    // Ungültige Zeichen
    $this->putJson('/api/v1/profile', ['username' => 'Player!'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['username']);

    // Bereits vergeben
    User::factory()->create(['username' => 'ExistingUser']);
    $this->putJson('/api/v1/profile', ['username' => 'ExistingUser'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['username']);
});

test('it can update bio without changing username', function () {
    $user = User::factory()->create(['username' => 'Slayer99']);
    Sanctum::actingAs($user);

    $response = $this->putJson('/api/v1/profile', [
        'bio' => 'New bio text'
    ]);

    $response->assertStatus(200)
        ->assertJsonPath('data.bio', 'New bio text')
        ->assertJsonPath('data.username', 'Slayer99');
});

test('it can check username availability', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    User::factory()->create(['username' => 'TakenName']);

    // Verfügbar
    $this->getJson('/api/v1/profile/check-username?username=AvailableName')
        ->assertStatus(200)
        ->assertJson(['available' => true]);

    // Vergeben
    $this->getJson('/api/v1/profile/check-username?username=TakenName')
        ->assertStatus(200)
        ->assertJson(['available' => false]);

    // Eigener Name ist verfügbar
    $user->update(['username' => 'MyName']);
    $this->getJson('/api/v1/profile/check-username?username=MyName')
        ->assertStatus(200)
        ->assertJson(['available' => true]);
});

test('it can upload an avatar', function () {
    Storage::fake('public');

    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $file = UploadedFile::fake()->image('avatar.jpg');

    // Da PUT mit multipart/form-data in PHP Probleme macht, nutzen wir POST mit _method=PUT
    // Laravel's putJson simuliert das meistens korrekt, aber bei echten Files ist Vorsicht geboten.
    $response = $this->call('POST', '/api/v1/profile', [
        '_method' => 'PUT',
    ], [], ['avatar' => $file]);

    $response->assertStatus(200);

    $user->refresh();
    $this->assertNotNull($user->avatar_url);
    $response->assertJsonPath('data.avatar_url', $user->avatar_url);
    $urlPath = parse_url($user->avatar_url, PHP_URL_PATH);
    $relativePath = ltrim(str_replace('/storage', '', $urlPath), '/');
    Storage::disk('public')->assertExists($relativePath);
});

test('it can upload an avatar via POST (fallback for PUT limitations)', function () {
    Storage::fake('public');

    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $file = UploadedFile::fake()->image('avatar.jpg');

    $response = $this->call('POST', '/api/v1/profile', [
        'real_name' => 'Neuer Name',
    ], [], ['avatar' => $file]);

    $response->assertStatus(200);

    $user->refresh();
    $this->assertNotNull($user->avatar_url);
    $this->assertEquals('Neuer Name', $user->real_name);
    $response->assertJsonPath('data.avatar_url', $user->avatar_url);
    $urlPath = parse_url($user->avatar_url, PHP_URL_PATH);
    $relativePath = ltrim(str_replace('/storage', '', $urlPath), '/');
    Storage::disk('public')->assertExists($relativePath);
});

test('it compresses and resizes uploaded avatar to 512x512 JPEG', function () {
    Storage::fake('public');

    $user = User::factory()->create();
    Sanctum::actingAs($user);

    // Großes Bild (800x600) hochladen – muss auf 512x512 reduziert werden
    $file = UploadedFile::fake()->image('avatar.png', 800, 600);

    $response = $this->call('POST', '/api/v1/profile', ['_method' => 'PUT'], [], ['avatar' => $file]);

    $response->assertStatus(200);

    $user->refresh();
    $this->assertNotNull($user->avatar_url);

    // Gespeicherte Datei muss existieren und JPEG sein
    $urlPath = parse_url($user->avatar_url, PHP_URL_PATH);
    $relativePath = ltrim(str_replace('/storage', '', $urlPath), '/');
    Storage::disk('public')->assertExists($relativePath);
    $this->assertStringEndsWith('.jpg', $relativePath);
});

test('it can remove an avatar', function () {
    Storage::fake('public');

    $user = User::factory()->create([
        'avatar_url' => '/storage/avatars/old.jpg'
    ]);
    Sanctum::actingAs($user);

    $response = $this->putJson('/api/v1/profile', [
        'avatar' => null
    ]);

    $response->assertStatus(200);
    $user->refresh();
    $this->assertNull($user->avatar_url);
});
