<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Str;

class UsernameGeneratorService
{
    private const MAX_BASE_LENGTH = 12;
    private const MAX_ATTEMPTS    = 20;

    public function generate(string $realName, string $email): string
    {
        $base = $this->buildBase($realName, $email);

        for ($i = 0; $i < self::MAX_ATTEMPTS; $i++) {
            $number    = $i < 10 ? random_int(10, 99) : random_int(100, 999);
            $candidate = $this->buildCandidate($base, (string) $number);

            if (!User::where('username', $candidate)->exists()) {
                return $candidate;
            }
        }

        // Last-resort fallback: shorten base and use a 4-digit number
        return substr($base, 0, 8) . random_int(1000, 9999);
    }

    private function buildBase(string $realName, string $email): string
    {
        $base = $this->baseFromRealName($realName);

        if (strlen($base) < 2) {
            $base = $this->baseFromEmail($email);
        }

        if (strlen($base) < 2) {
            $base = 'User';
        }

        return substr($base, 0, self::MAX_BASE_LENGTH);
    }

    private function baseFromRealName(string $realName): string
    {
        $parts = preg_split('/\s+/', trim($realName), -1, PREG_SPLIT_NO_EMPTY);

        if (empty($parts)) {
            return '';
        }

        $firstName = $this->sanitize($parts[0]);

        if (count($parts) >= 2) {
            $lastInitial = $this->sanitize(Str::substr($parts[1], 0, 1));
            return $firstName . $lastInitial;
        }

        return $firstName;
    }

    private function baseFromEmail(string $email): string
    {
        return $this->sanitize(Str::before($email, '@'));
    }

    private function sanitize(string $input): string
    {
        return (string) preg_replace('/[^a-zA-Z0-9]/', '', $input);
    }

    private function buildCandidate(string $base, string $number): string
    {
        $maxBase   = 20 - strlen($number);
        $trimmed   = substr($base, 0, $maxBase);
        $candidate = $trimmed . $number;

        // Ensure minimum length of 3
        if (strlen($candidate) < 3) {
            $candidate = str_pad($candidate, 3, '0');
        }

        return $candidate;
    }
}
