<?php

use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Auth\AppleIdTokenVerifier;
use App\Services\Auth\GoogleIdTokenVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

function authToken(User $user): string
{
    return $user->createToken('test-device')->plainTextToken;
}

test('providers endpoint lazily migrates legacy google_sub', function () {
    $user = User::factory()->create(['google_sub' => 'legacy-google', 'password' => null]);

    $this->withToken(authToken($user))
        ->getJson('/api/v1/account/providers')
        ->assertOk()
        ->assertJsonPath('password_set', false)
        ->assertJsonPath('providers.0.provider', 'google')
        ->assertJsonPath('providers.0.linked', true)
        ->assertJsonPath('providers.1.provider', 'apple')
        ->assertJsonPath('providers.1.linked', false);

    expect($user->fresh()->google_sub)->toBeNull();
    expect(SocialAccount::where('provider', 'google')
        ->where('provider_user_id', 'legacy-google')
        ->where('user_id', $user->id)
        ->exists())->toBeTrue();
});

test('linking google to a fresh account succeeds', function () {
    $user = User::factory()->create(['google_sub' => null, 'password' => Hash::make('Sup3r$ecret!!')]);

    $this->mock(GoogleIdTokenVerifier::class, function ($mock) {
        $mock->shouldReceive('verify')->once()->andReturn([
            'sub' => 'new-google-id',
            'email' => 'me@gmail.com',
        ]);
    });

    $this->withToken(authToken($user))
        ->postJson('/api/v1/account/providers/google/link', ['id_token' => 'tok'])
        ->assertOk()
        ->assertJsonPath('linked', true);

    expect(SocialAccount::where('user_id', $user->id)->where('provider', 'google')->exists())->toBeTrue();
});

test('linking google that belongs to another account returns conflict with previews', function () {
    $current = User::factory()->create(['google_sub' => null, 'password' => Hash::make('Sup3r$ecret!!')]);
    $current->playerStats()->create(['level' => 3, 'xp' => 200, 'points' => 45, 'current_hp' => 100, 'max_hp' => 100, 'status' => 'NORMAL']);

    $other = User::factory()->create(['google_sub' => null]);
    $other->playerStats()->create(['level' => 12, 'xp' => 4500, 'points' => 320, 'current_hp' => 100, 'max_hp' => 100, 'status' => 'NORMAL']);
    SocialAccount::create(['user_id' => $other->id, 'provider' => 'google', 'provider_user_id' => 'shared-google']);

    $this->mock(GoogleIdTokenVerifier::class, function ($mock) {
        $mock->shouldReceive('verify')->once()->andReturn(['sub' => 'shared-google', 'email' => 'shared@gmail.com']);
    });

    $this->withToken(authToken($current))
        ->postJson('/api/v1/account/providers/google/link', ['id_token' => 'tok'])
        ->assertStatus(409)
        ->assertJsonPath('conflict', true)
        ->assertJsonPath('current_account.xp', 200)
        ->assertJsonPath('current_account.coins', 45)
        ->assertJsonPath('existing_account.xp', 4500)
        ->assertJsonPath('existing_account.level', 12);
});

test('merge moves provider to current account and deletes old one', function () {
    $current = User::factory()->create(['google_sub' => null, 'password' => Hash::make('Sup3r$ecret!!')]);
    $other = User::factory()->create(['google_sub' => null]);
    SocialAccount::create(['user_id' => $other->id, 'provider' => 'google', 'provider_user_id' => 'shared-google']);

    $this->mock(GoogleIdTokenVerifier::class, function ($mock) {
        $mock->shouldReceive('verify')->once()->andReturn(['sub' => 'shared-google', 'email' => 'shared@gmail.com']);
    });

    $this->withToken(authToken($current))
        ->postJson('/api/v1/account/providers/merge', ['provider' => 'google', 'provider_token' => 'tok'])
        ->assertOk()
        ->assertJsonPath('merged', true);

    expect(User::find($other->id))->toBeNull();
    expect(SocialAccount::where('provider_user_id', 'shared-google')->first()->user_id)->toBe($current->id);
});

test('unlinking the last provider without password is rejected', function () {
    $user = User::factory()->create(['google_sub' => null, 'password' => null]);
    SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'only-google']);

    $this->withToken(authToken($user))
        ->deleteJson('/api/v1/account/providers/google')
        ->assertStatus(422)
        ->assertJsonPath('error', 'last_provider');

    expect(SocialAccount::where('user_id', $user->id)->count())->toBe(1);
});

test('unlinking a provider works when a password remains', function () {
    $user = User::factory()->create(['google_sub' => null, 'password' => Hash::make('Sup3r$ecret!!')]);
    SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'only-google']);

    $this->withToken(authToken($user))
        ->deleteJson('/api/v1/account/providers/google')
        ->assertOk();

    expect(SocialAccount::where('user_id', $user->id)->count())->toBe(0);
});

test('removing the only password without social account is rejected', function () {
    $user = User::factory()->create(['google_sub' => null, 'password' => Hash::make('Sup3r$ecret!!')]);

    $this->withToken(authToken($user))
        ->deleteJson('/api/v1/account/password')
        ->assertStatus(422)
        ->assertJsonPath('error', 'last_provider');
});

test('set password rejects email taken by another user', function () {
    $other = User::factory()->create(['email' => 'taken@example.com']);
    $user = User::factory()->create(['google_sub' => null]);
    SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'g']);

    $this->withToken(authToken($user))
        ->postJson('/api/v1/account/password/set', ['email' => 'taken@example.com', 'password' => 'Sup3r$ecret!!'])
        ->assertStatus(422)
        ->assertJsonPath('error', 'email_taken');
});

test('change password validates the current password', function () {
    $user = User::factory()->create(['password' => Hash::make('OldP4ss$word!!')]);

    $this->withToken(authToken($user))
        ->postJson('/api/v1/account/password/change', ['current_password' => 'wrong', 'new_password' => 'New$ecret123!!'])
        ->assertStatus(422)
        ->assertJsonPath('error', 'invalid_current_password');

    $this->withToken(authToken($user))
        ->postJson('/api/v1/account/password/change', ['current_password' => 'OldP4ss$word!!', 'new_password' => 'New$ecret123!!'])
        ->assertOk();

    expect(Hash::check('New$ecret123!!', $user->fresh()->password))->toBeTrue();
});

test('delete account removes the user and social accounts', function () {
    $user = User::factory()->create(['google_sub' => null]);
    SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'g']);

    $this->withToken(authToken($user))
        ->deleteJson('/api/v1/account')
        ->assertOk()
        ->assertJsonPath('deleted', true);

    expect(User::find($user->id))->toBeNull();
    expect(SocialAccount::where('user_id', $user->id)->count())->toBe(0);
});

test('apple login creates a new account on first sign-in', function () {
    config(['services.apple.bundle_id' => 'app.questify.ios']);

    $this->mock(AppleIdTokenVerifier::class, function ($mock) {
        $mock->shouldReceive('verify')->once()->andReturn([
            'sub' => 'apple-user-1',
            'email' => 'relay@privaterelay.appleid.com',
            'iss' => 'https://appleid.apple.com',
            'aud' => 'app.questify.ios',
            'exp' => time() + 3600,
        ]);
    });

    $this->postJson('/api/v1/auth/apple', [
        'identity_token' => 'jwt',
        'full_name' => 'Rick Sanchez',
        'device_name' => 'iphone-15',
    ])->assertOk()->assertJsonStructure(['token', 'refresh_token', 'player_profile']);

    $account = SocialAccount::where('provider', 'apple')->where('provider_user_id', 'apple-user-1')->first();
    expect($account)->not->toBeNull();
    expect($account->user->email)->toBe('relay@privaterelay.appleid.com');
});

test('apple login returns existing account on subsequent sign-in', function () {
    config(['services.apple.bundle_id' => 'app.questify.ios']);

    $user = User::factory()->create(['google_sub' => null]);
    SocialAccount::create(['user_id' => $user->id, 'provider' => 'apple', 'provider_user_id' => 'apple-user-1']);

    $this->mock(AppleIdTokenVerifier::class, function ($mock) {
        $mock->shouldReceive('verify')->once()->andReturn(['sub' => 'apple-user-1', 'exp' => time() + 3600]);
    });

    $this->postJson('/api/v1/auth/apple', ['identity_token' => 'jwt'])
        ->assertOk()
        ->assertJsonPath('player_profile.id', $user->id);

    expect(User::count())->toBe(1);
});

test('apple login rejects an invalid token', function () {
    $this->mock(AppleIdTokenVerifier::class, function ($mock) {
        $mock->shouldReceive('verify')->once()->andReturnNull();
    });

    $this->postJson('/api/v1/auth/apple', ['identity_token' => 'bad'])
        ->assertStatus(401);
});
