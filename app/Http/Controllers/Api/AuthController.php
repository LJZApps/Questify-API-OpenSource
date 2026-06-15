<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FcmToken;
use App\Models\RefreshToken;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Auth\AccountMigrationService;
use App\Services\Auth\AppleIdTokenVerifier;
use App\Services\Auth\AuthMailService;
use App\Services\Auth\AuthService;
use App\Services\Auth\GoogleIdTokenVerifier;
use App\Services\UsernameGeneratorService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly GoogleIdTokenVerifier $googleIdTokenVerifier,
        private readonly AppleIdTokenVerifier $appleIdTokenVerifier,
        private readonly AuthMailService $authMailService,
        private readonly UsernameGeneratorService $usernameGeneratorService,
        private readonly AccountMigrationService $accountMigrationService,
    ) {
    }

    public function register(Request $request)
    {
        $validated = $request->validate([
            'real_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'password' => $this->passwordRules(),
            'device_name' => ['required', 'string', 'max:255'],
        ]);

        $email = $this->authService->normalizeEmail($validated['email']);

        if ($this->findUserByEmail($email)) {
            return response()->json([
                'message' => 'An account with this email already exists. Use login or Google sign-in.',
            ], 422);
        }

        $username = $this->usernameGeneratorService->generate(trim($validated['real_name']), $email);

        $user = User::create([
            'real_name' => trim($validated['real_name']),
            'email'     => $email,
            'password'  => $validated['password'],
            'username'  => $username,
        ]);

        [$token, $refreshToken] = $this->authService->issueTokenPair($user, $validated['device_name']);
        $this->authMailService->sendWelcome($user);

        return response()->json($this->authService->buildAuthResponse($user, $token, $refreshToken), 201);
    }

    public function login(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:255'],
        ]);

        $email = $this->authService->normalizeEmail($validated['email']);
        $user = $this->findUserByEmail($email);

        if (!$user || !$user->password || !Hash::check($validated['password'], $user->password)) {
            return response()->json(['message' => 'Invalid credentials.'], 401);
        }

        [$token, $refreshToken] = $this->authService->issueTokenPair($user, $validated['device_name']);
        $this->authMailService->sendLoginAlert(
            user: $user,
            provider: 'email_password',
            deviceName: $validated['device_name'],
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return response()->json($this->authService->buildAuthResponse($user, $token, $refreshToken));
    }

    public function googleMobile(Request $request)
    {
        $validated = $request->validate([
            'id_token' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:255'],
        ]);

        $payload = $this->googleIdTokenVerifier->verify($validated['id_token']);

        if (!$payload) {
            return response()->json(['message' => 'Invalid Google token.'], 401);
        }

        $googleSub = $payload['sub'] ?? null;
        $emailClaim = $payload['email'] ?? null;
        $emailVerified = $this->toBool($payload['email_verified'] ?? false);

        if (!is_string($googleSub) || !is_string($emailClaim) || !$emailVerified) {
            return response()->json(['message' => 'Invalid Google token claims.'], 401);
        }

        $email = $this->authService->normalizeEmail($emailClaim);

        // 1. Primär: Provider-ID in social_accounts suchen.
        $user = SocialAccount::query()
            ->where('provider', SocialAccount::PROVIDER_GOOGLE)
            ->where('provider_user_id', $googleSub)
            ->first()?->user;

        if (!$user) {
            // 2. Fallback: alte google_sub-Spalte (Lazy-Migration für ältere App-Versionen).
            $legacyUser = User::where('google_sub', $googleSub)->first();

            if ($legacyUser) {
                $this->accountMigrationService->ensureMigrated($legacyUser);
                $user = $legacyUser;
            }
        }

        if (!$user) {
            // 3. Bestehender E-Mail-Account: Google verknüpfen (verhindert Dubletten
            //    und Kollisionen mit der unique email-Spalte).
            $existingByEmail = $this->findUserByEmail($email);

            if ($existingByEmail) {
                $this->createSocialAccount($existingByEmail, SocialAccount::PROVIDER_GOOGLE, $googleSub, $email);
                $user = $existingByEmail;
            }
        }

        if (!$user) {
            // 4. Neuen User samt social_accounts-Eintrag anlegen.
            $googleRealName = $this->extractGoogleName($payload, $email);
            $googleUsername = $this->usernameGeneratorService->generate($googleRealName, $email);

            $user = User::create([
                'real_name'         => $googleRealName,
                'email'             => $email,
                'avatar_url'        => is_string($payload['picture'] ?? null) ? $payload['picture'] : null,
                'email_verified_at' => now(),
                'username'          => $googleUsername,
            ]);

            $this->createSocialAccount($user, SocialAccount::PROVIDER_GOOGLE, $googleSub, $email);
        }

        if (!$user->email_verified_at) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        [$token, $refreshToken] = $this->authService->issueTokenPair($user, $validated['device_name']);
        $this->authMailService->sendLoginAlert(
            user: $user,
            provider: 'google_mobile',
            deviceName: $validated['device_name'],
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return response()->json($this->authService->buildAuthResponse($user, $token, $refreshToken));
    }

    public function apple(Request $request)
    {
        $validated = $request->validate([
            'identity_token' => ['required', 'string'],
            'full_name'      => ['nullable', 'string', 'max:255'],
            // Apple Relay-Emails werden vollständig akzeptiert – keine strikte E-Mail-Validierung.
            'email'          => ['nullable', 'string', 'max:255'],
            'device_name'    => ['nullable', 'string', 'max:255'],
        ]);

        $claims = $this->appleIdTokenVerifier->verify($validated['identity_token']);

        if (!$claims) {
            return response()->json(['message' => 'Invalid Apple token.'], 401);
        }

        $appleSub = (string) $claims['sub'];
        $deviceName = trim($validated['device_name'] ?? '') ?: 'Apple Device';

        // E-Mail nur beim ersten Login im Claim/Body vorhanden.
        $emailClaim = $claims['email'] ?? $validated['email'] ?? null;
        $email = is_string($emailClaim) && $emailClaim !== ''
            ? $this->authService->normalizeEmail($emailClaim)
            : null;

        // 1. Provider-ID in social_accounts suchen.
        $user = SocialAccount::query()
            ->where('provider', SocialAccount::PROVIDER_APPLE)
            ->where('provider_user_id', $appleSub)
            ->first()?->user;

        if (!$user && $email) {
            // 2. Bestehender E-Mail-Account: Apple verknüpfen (vermeidet Dubletten/Kollisionen).
            $existingByEmail = $this->findUserByEmail($email);

            if ($existingByEmail) {
                $this->createSocialAccount($existingByEmail, SocialAccount::PROVIDER_APPLE, $appleSub, $email);
                $user = $existingByEmail;
            }
        }

        if (!$user) {
            // 3. Neuen User samt social_accounts-Eintrag anlegen.
            $effectiveEmail = $email ?: ($appleSub.'@appleid.local');
            $realName = trim((string) ($validated['full_name'] ?? '')) ?: Str::before($effectiveEmail, '@');
            $username = $this->usernameGeneratorService->generate($realName, $effectiveEmail);

            $user = User::create([
                'real_name'         => $realName,
                'email'             => $effectiveEmail,
                'email_verified_at' => now(),
                'username'          => $username,
            ]);

            $this->createSocialAccount($user, SocialAccount::PROVIDER_APPLE, $appleSub, $email);
        }

        if (!$user->email_verified_at) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        [$token, $refreshToken] = $this->authService->issueTokenPair($user, $deviceName);
        $this->authMailService->sendLoginAlert(
            user: $user,
            provider: 'apple',
            deviceName: $deviceName,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return response()->json($this->authService->buildAuthResponse($user, $token, $refreshToken));
    }

    public function refresh(Request $request)
    {
        $validated = $request->validate([
            'refresh_token' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:255'],
        ]);

        $tokenHash = hash('sha256', $validated['refresh_token']);

        $refreshToken = RefreshToken::where('token_hash', $tokenHash)
            ->where('device_name', trim($validated['device_name']))
            ->first();

        if (!$refreshToken || $refreshToken->isExpired()) {
            return response()->json(['message' => 'Invalid or expired refresh token.'], 401);
        }

        $user = $refreshToken->user;

        // Token Rotation: delete before issuing to prevent reuse
        $refreshToken->delete();

        [$token, $newRefreshToken] = $this->authService->issueTokenPair($user, $validated['device_name']);

        return response()->json($this->authService->buildAuthResponse($user, $token, $newRefreshToken));
    }

    public function forgotPassword(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
        ]);

        $normalizedEmail = $this->authService->normalizeEmail($validated['email']);
        $resolvedEmail = $this->findUserByEmail($normalizedEmail)?->email ?? $normalizedEmail;

        Password::sendResetLink(['email' => $resolvedEmail]);

        return response()->json([
            'message' => 'If an account with this email exists, a reset link has been sent.',
        ]);
    }

    public function resetPassword(Request $request)
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'password' => $this->passwordRules(),
        ]);

        $normalizedEmail = $this->authService->normalizeEmail($validated['email']);
        $resolvedEmail = $this->findUserByEmail($normalizedEmail)?->email ?? $normalizedEmail;

        $status = Password::reset([
            'email' => $resolvedEmail,
            'token' => $validated['token'],
            'password' => $validated['password'],
            'password_confirmation' => (string) $request->input('password_confirmation'),
        ], function (User $user, string $password): void {
            $user->forceFill(['password' => $password])->save();
            $user->tokens()->delete();
            $user->refreshTokens()->delete();
            $this->authMailService->sendPasswordChanged($user);

            event(new PasswordReset($user));
        });

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json(['message' => __($status)], 422);
        }

        return response()->json(['message' => __($status)]);
    }

    public function logout(Request $request)
    {
        $user = $request->user();
        $tokenName = $user?->currentAccessToken()?->name;

        $user?->currentAccessToken()?->delete();

        if ($tokenName) {
            $user->refreshTokens()->where('device_name', $tokenName)->delete();
            FcmToken::where('user_id', $user->id)->where('device_name', $tokenName)->delete();
        }

        return response()->json(['message' => 'Logged out.']);
    }

    private function passwordRules(): array
    {
        return [
            'required',
            'string',
            'confirmed',
            PasswordRule::min(12)
                ->letters()
                ->mixedCase()
                ->numbers()
                ->symbols(),
        ];
    }

    private function createSocialAccount(User $user, string $provider, string $providerUserId, ?string $providerEmail): SocialAccount
    {
        return SocialAccount::firstOrCreate(
            ['provider' => $provider, 'provider_user_id' => $providerUserId],
            ['user_id' => $user->id, 'provider_email' => $providerEmail]
        );
    }

    private function findUserByEmail(string $normalizedEmail): ?User
    {
        return User::query()
            ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
            ->first();
    }

    private function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_string($value)) {
            return in_array(mb_strtolower($value), ['1', 'true', 'yes'], true);
        }

        if (is_int($value)) {
            return $value === 1;
        }

        return false;
    }

    private function extractGoogleName(array $payload, string $normalizedEmail): string
    {
        $candidate = $payload['name'] ?? null;

        if (is_string($candidate) && trim($candidate) !== '') {
            return trim($candidate);
        }

        return Str::before($normalizedEmail, '@');
    }
}
