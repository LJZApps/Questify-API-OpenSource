<?php

use App\Support\FeatureRolloutConfig;

test('it loads rollout settings from yaml', function () {
    $yaml = <<<'YAML'
features:
  hub_ui:
    public: true
    global_enabled: null
    rollout_percentage: 35
  internal_ops:
    public: false
    global_enabled: true
    rollout_percentage: 0
YAML;

    $path = storage_path('framework/testing/feature_settings_test.yaml');
    @mkdir(dirname($path), 0777, true);
    file_put_contents($path, $yaml);

    config(['feature_settings.yaml_path' => $path]);

    $rolloutConfig = app(FeatureRolloutConfig::class);
    $features = $rolloutConfig->all();

    expect($features['hub_ui']['rollout_percentage'])->toBe(35);
    expect($features['hub_ui']['global_enabled'])->toBeNull();
    expect($features['internal_ops']['global_enabled'])->toBeTrue();
    expect($rolloutConfig->publicFeatureNames())->toBe(['hub_ui']);

    @unlink($path);
});

test('it rejects invalid rollout percentage in yaml', function () {
    $yaml = <<<'YAML'
features:
  hub_ui:
    public: true
    global_enabled: null
    rollout_percentage: 150
YAML;

    $path = storage_path('framework/testing/feature_settings_invalid_test.yaml');
    @mkdir(dirname($path), 0777, true);
    file_put_contents($path, $yaml);

    config(['feature_settings.yaml_path' => $path]);

    $rolloutConfig = app(FeatureRolloutConfig::class);

    expect(fn () => $rolloutConfig->all())
        ->toThrow(RuntimeException::class);

    @unlink($path);
});
