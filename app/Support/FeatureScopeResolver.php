<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class FeatureScopeResolver
{
    public function resolve(Request $request): User|string
    {
        $user = $request->user('sanctum') ?? $request->user();

        if ($user instanceof User) {
            return $user;
        }

        $deviceId = $request->header('X-Device-ID');

        if (!is_null($deviceId) && $deviceId !== '') {
            if (!is_string($deviceId) || strlen($deviceId) > 128 || !preg_match('/^[A-Za-z0-9._:-]+$/', $deviceId)) {
                throw ValidationException::withMessages([
                    'X-Device-ID' => [
                        'The X-Device-ID header must be at most 128 characters and only contain letters, numbers, dot, underscore, colon, or hyphen.',
                    ],
                ]);
            }

            return 'guest:'.hash('sha256', $deviceId);
        }

        $ipAddress = $request->ip() ?? 'unknown-ip';
        $userAgent = (string) $request->userAgent();

        return 'guest:fallback:'.hash('sha256', "{$ipAddress}|{$userAgent}");
    }
}
