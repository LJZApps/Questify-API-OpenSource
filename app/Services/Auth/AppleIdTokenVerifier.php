<?php

namespace App\Services\Auth;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Verifiziert ein von Apple signiertes `identity_token` (JWT) für den nativen
 * "Sign in with Apple"-Flow. Der iOS-Client schickt das Token direkt ans Backend.
 */
class AppleIdTokenVerifier
{
    private const APPLE_ISSUER = 'https://appleid.apple.com';
    private const APPLE_KEYS_URL = 'https://appleid.apple.com/auth/keys';
    private const KEYS_CACHE_KEY = 'apple_auth_keys';
    private const KEYS_CACHE_TTL_HOURS = 24;

    /**
     * Verifiziert das Token und gibt die Claims als Array zurück, oder null wenn ungültig.
     *
     * @return array<string, mixed>|null
     */
    public function verify(string $identityToken): ?array
    {
        $bundleId = config('services.apple.bundle_id');

        if (empty($bundleId)) {
            return null;
        }

        try {
            $keys = JWK::parseKeySet($this->fetchAppleKeys());

            $decoded = (array) JWT::decode($identityToken, $keys);
        } catch (\Throwable) {
            return null;
        }

        if (($decoded['iss'] ?? null) !== self::APPLE_ISSUER) {
            return null;
        }

        if (($decoded['aud'] ?? null) !== $bundleId) {
            return null;
        }

        // `exp` wird bereits von JWT::decode() geprüft; hier defensiv noch einmal.
        if (!isset($decoded['exp']) || $decoded['exp'] <= time()) {
            return null;
        }

        if (empty($decoded['sub'])) {
            return null;
        }

        return $decoded;
    }

    /**
     * Lädt das Apple-JWKS und cached es für 24 Stunden.
     *
     * @return array<string, mixed>
     */
    private function fetchAppleKeys(): array
    {
        return Cache::remember(
            self::KEYS_CACHE_KEY,
            now()->addHours(self::KEYS_CACHE_TTL_HOURS),
            function (): array {
                $response = Http::acceptJson()->get(self::APPLE_KEYS_URL);
                $response->throw();

                return $response->json();
            }
        );
    }
}
