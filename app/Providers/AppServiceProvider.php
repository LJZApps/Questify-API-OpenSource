<?php

namespace App\Providers;

use App\Models\User;
use App\Services\GrowthBookService;
use App\Support\FeatureRolloutConfig;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Lottery;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Pennant\Feature;
use Psr\SimpleCache\CacheInterface;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(GrowthBookService::class, function ($app) {
            return new GrowthBookService(
                cache: $app->make(CacheInterface::class),
                clientKey: (string) config('growthbook.client_key', ''),
                apiHost: (string) config('growthbook.api_host', 'https://cdn.growthbook.io'),
                cacheTtl: (int) config('growthbook.cache_ttl', 60),
            );
        });
    }

    public function boot(FeatureRolloutConfig $featureRolloutConfig): void
    {
        if (class_exists(Feature::class)) {
            $growthbookEnabled = (bool) config('growthbook.enabled', false);

            foreach ($featureRolloutConfig->all() as $featureName => $settings) {
                Feature::define($featureName, function ($scope) use ($settings, $featureName, $growthbookEnabled) {
                    // Min version code gate: if set, the user must have at least one FCM token
                    // registered from an app version >= the minimum. Old apps that never sent a
                    // version code (app_version_code IS NULL) are treated as too old.
                    $minVersionCode = $settings['min_app_version_code'] ?? null;
                    if (!is_null($minVersionCode) && $scope instanceof User) {
                        $hasCompatibleToken = $scope->fcmTokens()
                            ->where('app_version_code', '>=', $minVersionCode)
                            ->exists();
                        if (!$hasCompatibleToken) {
                            return false;
                        }
                    }

                    if ($growthbookEnabled) {
                        /** @var GrowthBookService $growthBook */
                        $growthBook = app(GrowthBookService::class);
                        return $growthBook->isOn($featureName, $growthBook->attributesForScope($scope));
                    }

                    if (is_bool($settings['global_enabled'])) {
                        return $settings['global_enabled'];
                    }

                    $rolloutPercentage = $settings['rollout_percentage'];

                    if ($rolloutPercentage <= 0) {
                        return false;
                    }

                    if ($rolloutPercentage >= 100) {
                        return true;
                    }

                    return Lottery::odds($rolloutPercentage, 100);
                });
            }
        }

        RateLimiter::for('auth-register', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip().'|register|'.$this->normalizeEmailInput($request->input('email')));
        });

        RateLimiter::for('auth-login', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip().'|login|'.$this->normalizeEmailInput($request->input('email')));
        });

        RateLimiter::for('auth-google-mobile', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip().'|google-mobile');
        });

        RateLimiter::for('auth-apple', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip().'|apple');
        });

        RateLimiter::for('auth-forgot-password', function (Request $request) {
            return Limit::perMinute(3)->by($request->ip().'|forgot|'.$this->normalizeEmailInput($request->input('email')));
        });

        RateLimiter::for('auth-reset-password', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip().'|reset|'.$this->normalizeEmailInput($request->input('email')));
        });

        RateLimiter::for('auth-refresh', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip().'|refresh');
        });

        RateLimiter::for('feature-settings', function (Request $request) {
            $key = $request->header('X-Device-ID') ?: $request->ip();
            return Limit::perMinute(30)->by($key.'|feature-settings');
        });

        ResetPassword::createUrlUsing(function (User $user, string $token): string {
            $baseUrl = rtrim((string) config('app.password_reset_url', config('app.url').'/reset-password'), '/');

            return $baseUrl.'?token='.urlencode($token).'&email='.urlencode($user->getEmailForPasswordReset());
        });
    }

    private function normalizeEmailInput(mixed $email): string
    {
        if (!is_string($email)) {
            return 'unknown-email';
        }

        return mb_strtolower(trim($email));
    }
}
