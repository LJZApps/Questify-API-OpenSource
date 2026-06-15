<?php

namespace App\Support;

use RuntimeException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

class FeatureRolloutConfig
{
    public function all(): array
    {
        $path = config('feature_settings.yaml_path', base_path('config/feature_settings.yaml'));

        if (!is_string($path) || $path === '') {
            throw new RuntimeException('The feature settings YAML path must be a non-empty string.');
        }

        if (!is_file($path)) {
            throw new RuntimeException("Feature settings YAML file not found at [{$path}].");
        }

        try {
            $raw = Yaml::parseFile($path);
        } catch (ParseException $exception) {
            throw new RuntimeException("Feature settings YAML could not be parsed: {$exception->getMessage()}", previous: $exception);
        }

        if (!is_array($raw)) {
            throw new RuntimeException('Feature settings YAML must resolve to an object.');
        }

        $features = $raw['features'] ?? [];

        if (!is_array($features)) {
            throw new RuntimeException('Feature settings YAML key [features] must be an object.');
        }

        $normalized = [];

        foreach ($features as $featureName => $definition) {
            if (!is_string($featureName) || $featureName === '') {
                throw new RuntimeException('Feature names in YAML must be non-empty strings.');
            }

            if (!is_array($definition)) {
                throw new RuntimeException("Feature [{$featureName}] must map to an object.");
            }

            $globalEnabled = $definition['global_enabled'] ?? null;
            if (!is_bool($globalEnabled) && !is_null($globalEnabled)) {
                throw new RuntimeException("Feature [{$featureName}] key [global_enabled] must be boolean or null.");
            }

            $rolloutPercentage = $definition['rollout_percentage'] ?? 0;
            if (is_string($rolloutPercentage) && ctype_digit($rolloutPercentage)) {
                $rolloutPercentage = (int) $rolloutPercentage;
            }

            if (!is_int($rolloutPercentage)) {
                throw new RuntimeException("Feature [{$featureName}] key [rollout_percentage] must be an integer between 0 and 100.");
            }

            if ($rolloutPercentage < 0 || $rolloutPercentage > 100) {
                throw new RuntimeException("Feature [{$featureName}] key [rollout_percentage] must be between 0 and 100.");
            }

            $public = $definition['public'] ?? false;
            if (!is_bool($public)) {
                throw new RuntimeException("Feature [{$featureName}] key [public] must be boolean.");
            }

            $minAppVersionCode = $definition['min_app_version_code'] ?? null;
            if (!is_null($minAppVersionCode)) {
                if (is_string($minAppVersionCode) && ctype_digit($minAppVersionCode)) {
                    $minAppVersionCode = (int) $minAppVersionCode;
                }
                if (!is_int($minAppVersionCode) || $minAppVersionCode < 1) {
                    throw new RuntimeException("Feature [{$featureName}] key [min_app_version_code] must be a positive integer or null.");
                }
            }

            $normalized[$featureName] = [
                'public' => $public,
                'global_enabled' => $globalEnabled,
                'rollout_percentage' => $rolloutPercentage,
                'min_app_version_code' => $minAppVersionCode,
            ];
        }

        return $normalized;
    }

    public function publicFeatureNames(): array
    {
        $publicFeatures = [];

        foreach ($this->all() as $featureName => $definition) {
            if (($definition['public'] ?? false) === true) {
                $publicFeatures[] = $featureName;
            }
        }

        return $publicFeatures;
    }
}
