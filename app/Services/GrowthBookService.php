<?php

namespace App\Services;

use App\Models\User;
use Growthbook\Growthbook;
use Psr\SimpleCache\CacheInterface;

class GrowthBookService
{
    private ?Growthbook $base = null;

    public function __construct(
        private readonly CacheInterface $cache,
        private readonly string $clientKey,
        private readonly string $apiHost,
        private readonly int $cacheTtl = 60,
    ) {}

    private function initialized(): Growthbook
    {
        if ($this->base === null) {
            $instance = Growthbook::create()->withCache($this->cache, $this->cacheTtl);
            $instance->initialize($this->clientKey, $this->apiHost);
            $this->base = $instance;
        }

        return $this->base;
    }

    public function isOn(string $feature, array $attributes = []): bool
    {
        $instance = empty($attributes)
            ? $this->initialized()
            : $this->initialized()->withAttributes($attributes);

        return $instance->isOn($feature);
    }

    public function getValue(string $feature, mixed $fallback = null, array $attributes = []): mixed
    {
        $instance = empty($attributes)
            ? $this->initialized()
            : $this->initialized()->withAttributes($attributes);

        return $instance->getValue($feature, $fallback);
    }

    public function attributesForScope(User|string $scope): array
    {
        if ($scope instanceof User) {
            return [
                'id' => (string) $scope->id,
                'username' => $scope->username,
                'email' => $scope->email,
            ];
        }

        return ['id' => $scope];
    }
}
