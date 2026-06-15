<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Auth\AccountMigrationService;
use App\Services\Auth\AppleIdTokenVerifier;
use App\Services\Auth\AuthService;
use App\Services\Auth\GoogleIdTokenVerifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AccountController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly GoogleIdTokenVerifier $googleIdTokenVerifier,
        private readonly AppleIdTokenVerifier $appleIdTokenVerifier,
        private readonly AccountMigrationService $accountMigrationService,
    ) {
    }

    public function providers(Request $request)
    {
        $user = $request->user();
        $this->accountMigrationService->ensureMigrated($user);

        $accounts = $user->socialAccounts()->get()->keyBy('provider');

        $providers = collect(SocialAccount::PROVIDERS)->map(function (string $provider) use ($accounts) {
            $account = $accounts->get($provider);

            $entry = [
                'provider' => $provider,
                'linked'   => $account !== null,
            ];

            if ($account) {
                $entry['provider_email'] = $account->provider_email;
            }

            return $entry;
        })->values();

        return response()->json([
            'providers'    => $providers,
            'password_set' => !empty($user->password),
        ]);
    }

    public function linkGoogle(Request $request)
    {
        $user = $request->user();
        $this->accountMigrationService->ensureMigrated($user);

        $validated = $request->validate([
            'id_token' => ['required', 'string'],
        ]);

        $payload = $this->googleIdTokenVerifier->verify($validated['id_token']);

        if (!$payload || empty($payload['sub'])) {
            return response()->json(['message' => 'Invalid Google token.'], 401);
        }

        $googleSub = (string) $payload['sub'];
        $providerEmail = isset($payload['email']) && is_string($payload['email'])
            ? $this->authService->normalizeEmail($payload['email'])
            : null;

        $existing = SocialAccount::query()
            ->where('provider', SocialAccount::PROVIDER_GOOGLE)
            ->where('provider_user_id', $googleSub)
            ->first();

        if ($existing) {
            if ($existing->user_id === $user->id) {
                // Bereits mit diesem Account verknüpft.
                return response()->json(['linked' => true]);
            }

            // Gehört zu einem anderen Account -> Konflikt mit Preview-Daten.
            return response()->json([
                'conflict'         => true,
                'current_account'  => $this->accountPreview($user),
                'existing_account' => $this->accountPreview($existing->user),
            ], 409);
        }

        SocialAccount::create([
            'user_id'          => $user->id,
            'provider'         => SocialAccount::PROVIDER_GOOGLE,
            'provider_user_id' => $googleSub,
            'provider_email'   => $providerEmail,
        ]);

        return response()->json(['linked' => true]);
    }

    public function linkApple(Request $request)
    {
        $user = $request->user();
        $this->accountMigrationService->ensureMigrated($user);

        $validated = $request->validate([
            'identity_token' => ['required', 'string'],
            'full_name'      => ['nullable', 'string', 'max:255'],
            'email'          => ['nullable', 'string', 'max:255'],
        ]);

        $claims = $this->appleIdTokenVerifier->verify($validated['identity_token']);

        if (!$claims || empty($claims['sub'])) {
            return response()->json(['message' => 'Invalid Apple token.'], 401);
        }

        $appleSub = (string) $claims['sub'];
        $providerEmail = isset($claims['email']) && is_string($claims['email'])
            ? $this->authService->normalizeEmail($claims['email'])
            : (isset($validated['email']) && $validated['email'] !== ''
                ? $this->authService->normalizeEmail($validated['email'])
                : null);

        $existing = SocialAccount::query()
            ->where('provider', SocialAccount::PROVIDER_APPLE)
            ->where('provider_user_id', $appleSub)
            ->first();

        if ($existing) {
            if ($existing->user_id === $user->id) {
                return response()->json(['linked' => true]);
            }

            return response()->json([
                'conflict'         => true,
                'current_account'  => $this->accountPreview($user),
                'existing_account' => $this->accountPreview($existing->user),
            ], 409);
        }

        SocialAccount::create([
            'user_id'          => $user->id,
            'provider'         => SocialAccount::PROVIDER_APPLE,
            'provider_user_id' => $appleSub,
            'provider_email'   => $providerEmail,
        ]);

        return response()->json(['linked' => true]);
    }

    public function merge(Request $request)
    {
        $user = $request->user();
        $this->accountMigrationService->ensureMigrated($user);

        $validated = $request->validate([
            'provider'       => ['required', 'string', 'in:'.implode(',', SocialAccount::PROVIDERS)],
            'provider_token' => ['required', 'string'],
        ]);

        $provider = $validated['provider'];
        $verified = $this->verifyProviderToken($provider, $validated['provider_token']);

        if (!$verified) {
            return response()->json(['message' => 'Invalid provider token.'], 401);
        }

        [$providerUserId, $providerEmail] = $verified;

        $existing = SocialAccount::query()
            ->where('provider', $provider)
            ->where('provider_user_id', $providerUserId)
            ->first();

        if ($existing && $existing->user_id === $user->id) {
            return response()->json(['merged' => true]);
        }

        DB::transaction(function () use ($existing, $user, $provider, $providerUserId, $providerEmail): void {
            if ($existing) {
                $oldUser = $existing->user;

                // Alten Account und seine Tokens/Provider-Verknüpfungen entfernen.
                $oldUser->tokens()->delete();
                $oldUser->refreshTokens()->delete();
                $oldUser->delete(); // social_accounts werden per cascade gelöscht
            }

            // Provider-ID dem aktuellen Account hinzufügen.
            SocialAccount::create([
                'user_id'          => $user->id,
                'provider'         => $provider,
                'provider_user_id' => $providerUserId,
                'provider_email'   => $providerEmail,
            ]);
        });

        return response()->json(['merged' => true]);
    }

    public function unlinkProvider(Request $request, string $provider)
    {
        $user = $request->user();
        $this->accountMigrationService->ensureMigrated($user);

        if (!in_array($provider, SocialAccount::PROVIDERS, true)) {
            return response()->json(['message' => 'Unknown provider.'], 404);
        }

        $remainingMethods = $user->socialAccounts()->where('provider', '!=', $provider)->count()
            + (!empty($user->password) ? 1 : 0);

        if ($remainingMethods < 1) {
            return response()->json(['error' => 'last_provider'], 422);
        }

        $user->socialAccounts()->where('provider', $provider)->delete();

        return response()->json(['unlinked' => true]);
    }

    public function setPassword(Request $request)
    {
        $user = $request->user();
        $this->accountMigrationService->ensureMigrated($user);

        $validated = $request->validate([
            'email'    => ['required', 'string', 'email:rfc', 'max:255'],
            'password' => ['required', 'string', PasswordRule::min(12)->letters()->mixedCase()->numbers()->symbols()],
        ]);

        $email = $this->authService->normalizeEmail($validated['email']);

        $emailTakenByOther = User::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->where('id', '!=', $user->id)
            ->exists();

        if ($emailTakenByOther) {
            return response()->json(['error' => 'email_taken'], 422);
        }

        $user->forceFill([
            'email'    => $email,
            'password' => Hash::make($validated['password']),
        ])->save();

        return response()->json(['password_set' => true]);
    }

    public function removePassword(Request $request)
    {
        $user = $request->user();
        $this->accountMigrationService->ensureMigrated($user);

        if ($user->socialAccounts()->count() < 1) {
            return response()->json(['error' => 'last_provider'], 422);
        }

        $user->forceFill(['password' => null])->save();

        return response()->json(['password_set' => false]);
    }

    public function changePassword(Request $request)
    {
        $user = $request->user();
        $this->accountMigrationService->ensureMigrated($user);

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'new_password'     => ['required', 'string', PasswordRule::min(12)->letters()->mixedCase()->numbers()->symbols()],
        ]);

        if (empty($user->password) || !Hash::check($validated['current_password'], $user->password)) {
            return response()->json(['error' => 'invalid_current_password'], 422);
        }

        $user->forceFill(['password' => Hash::make($validated['new_password'])])->save();

        return response()->json(['password_changed' => true]);
    }

    public function destroy(Request $request)
    {
        $user = $request->user();
        $this->accountMigrationService->ensureMigrated($user);

        DB::transaction(function () use ($user): void {
            $user->tokens()->delete();
            $user->refreshTokens()->delete();
            $user->socialAccounts()->delete();
            $user->delete();
        });

        return response()->json(['deleted' => true]);
    }

    /**
     * @return array{xp: int, level: int, coins: int}
     */
    private function accountPreview(User $user): array
    {
        $stats = $this->authService->ensurePlayerStats($user);

        return [
            'xp'    => (int) $stats->xp,
            'level' => (int) $stats->level,
            'coins' => (int) $stats->points,
        ];
    }

    /**
     * Verifiziert ein Provider-Token und liefert [providerUserId, providerEmail] zurück.
     *
     * @return array{0: string, 1: string|null}|null
     */
    private function verifyProviderToken(string $provider, string $token): ?array
    {
        if ($provider === SocialAccount::PROVIDER_GOOGLE) {
            $payload = $this->googleIdTokenVerifier->verify($token);

            if (!$payload || empty($payload['sub'])) {
                return null;
            }

            $email = isset($payload['email']) && is_string($payload['email'])
                ? $this->authService->normalizeEmail($payload['email'])
                : null;

            return [(string) $payload['sub'], $email];
        }

        if ($provider === SocialAccount::PROVIDER_APPLE) {
            $claims = $this->appleIdTokenVerifier->verify($token);

            if (!$claims || empty($claims['sub'])) {
                return null;
            }

            $email = isset($claims['email']) && is_string($claims['email'])
                ? $this->authService->normalizeEmail($claims['email'])
                : null;

            return [(string) $claims['sub'], $email];
        }

        return null;
    }
}
