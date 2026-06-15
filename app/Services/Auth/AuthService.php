<?php

namespace App\Services\Auth;

use App\Models\RefreshToken;
use App\Models\User;
use Illuminate\Support\Str;

class AuthService
{
    const ACCESS_TOKEN_TTL_DAYS  = 7;
    const REFRESH_TOKEN_TTL_DAYS = 90;

    public function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public function issueToken(User $user, string $deviceName): string
    {
        $sanitizedDeviceName = trim($deviceName);
        $user->tokens()->where('name', $sanitizedDeviceName)->delete();
        return $user
            ->createToken($sanitizedDeviceName, ['*'], now()->addDays(self::ACCESS_TOKEN_TTL_DAYS))
            ->plainTextToken;
    }

    /**
     * Issues a new access+refresh token pair, replacing any existing pair for the device.
     * Returns [$plainAccessToken, $plainRefreshToken].
     */
    public function issueTokenPair(User $user, string $deviceName): array
    {
        $sanitizedDeviceName = trim($deviceName);

        $user->tokens()->where('name', $sanitizedDeviceName)->delete();
        $user->refreshTokens()->where('device_name', $sanitizedDeviceName)->delete();

        $plainAccessToken = $user
            ->createToken($sanitizedDeviceName, ['*'], now()->addDays(self::ACCESS_TOKEN_TTL_DAYS))
            ->plainTextToken;

        $plainRefreshToken = Str::random(80);
        RefreshToken::create([
            'user_id'     => $user->id,
            'token_hash'  => hash('sha256', $plainRefreshToken),
            'device_name' => $sanitizedDeviceName,
            'expires_at'  => now()->addDays(self::REFRESH_TOKEN_TTL_DAYS),
        ]);

        return [$plainAccessToken, $plainRefreshToken];
    }

    public function ensurePlayerStats(User $user)
    {
        return $user->playerStats ?: $user->playerStats()->create([
            'level' => 1,
            'xp' => 0,
            'points' => 0,
            'current_hp' => 100,
            'max_hp' => 100,
            'status' => 'NORMAL',
        ]);
    }

    public function buildAuthResponse(User $user, string $token, ?string $refreshToken = null): array
    {
        $stats = $this->ensurePlayerStats($user);

        $response = [
            'token' => $token,
            'player_profile' => [
                'id' => $user->id,
                'username' => $user->username,
                'level' => $stats->level,
                'needs_onboarding' => empty($user->username),
            ],
        ];

        if ($refreshToken !== null) {
            $response['refresh_token'] = $refreshToken;
        }

        return $response;
    }
}
