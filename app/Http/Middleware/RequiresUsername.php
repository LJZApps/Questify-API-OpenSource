<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequiresUsername
{
    private const MIN_VERSION = '0.16.1';

    public function handle(Request $request, Closure $next): Response
    {
        $appVersion = $request->header('X-App-Version');

        if ($appVersion && !$this->meetsMinimumVersion($appVersion, self::MIN_VERSION)) {
            return $next($request);
        }

        $user = $request->user();

        if ($user && empty($user->username)) {
            return response()->json([
                'message' => 'Username must be set before using the API.',
            ], 403);
        }

        return $next($request);
    }

    private function meetsMinimumVersion(string $version, string $minVersion): bool
    {
        return version_compare($version, $minVersion, '>=');
    }
}
