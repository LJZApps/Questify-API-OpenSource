<?php

namespace App\Services\Auth;

use Google\Auth\AccessToken;

class GoogleIdTokenVerifier
{
    public function __construct(private readonly AccessToken $accessToken = new AccessToken())
    {
    }

    public function verify(string $idToken): ?array
    {
        $audiences = array_values(array_filter(config('services.google.client_ids', [])));

        if ($audiences === []) {
            return null;
        }

        foreach ($audiences as $audience) {
            try {
                $payload = $this->accessToken->verify($idToken, [
                    'audience' => $audience,
                    'throwException' => true,
                ]);

                if (is_array($payload)) {
                    return $payload;
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }
}
