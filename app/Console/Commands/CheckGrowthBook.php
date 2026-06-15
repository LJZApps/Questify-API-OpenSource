<?php

namespace App\Console\Commands;

use App\Services\GrowthBookService;
use Illuminate\Console\Command;

class CheckGrowthBook extends Command
{
    protected $signature = 'growthbook:check
        {--feature= : Evaluate a specific feature flag (optionally with --user-id)}
        {--user-id= : User ID to use as scope when evaluating a feature}';

    protected $description = 'Test GrowthBook SDK connectivity and list loaded feature flags';

    public function handle(GrowthBookService $growthBook): int
    {
        $this->info('── GrowthBook Connection Check');
        $this->newLine();

        // ── Config ────────────────────────────────────────────────────────────
        $enabled   = config('growthbook.enabled');
        $apiHost   = config('growthbook.api_host');
        $clientKey = config('growthbook.client_key');
        $cacheTtl  = config('growthbook.cache_ttl');

        $this->line('  <fg=cyan>Config:</>');
        $this->line("    GROWTHBOOK_ENABLED    : " . ($enabled ? '<fg=green>true</>' : '<fg=yellow>false</>'));
        $this->line("    GROWTHBOOK_API_HOST   : {$apiHost}");
        $this->line("    GROWTHBOOK_CLIENT_KEY : " . $this->maskKey($clientKey));
        $this->line("    GROWTHBOOK_CACHE_TTL  : {$cacheTtl}s");
        $this->newLine();

        if (empty($clientKey)) {
            $this->error('  GROWTHBOOK_CLIENT_KEY is not set – cannot connect.');
            return self::FAILURE;
        }

        // ── Live HTTP check ───────────────────────────────────────────────────
        $url = rtrim($apiHost, '/') . '/api/features/' . $clientKey;
        $this->line("  <fg=cyan>Fetching:</> {$url}");

        $start = microtime(true);
        [$statusCode, $body, $error] = $this->fetchUrl($url);
        $ms = (int) round((microtime(true) - $start) * 1000);

        if ($error !== null) {
            $this->line("  <fg=red>✗ Request failed ({$ms}ms): {$error}</>");
            return self::FAILURE;
        }

        $parsed = json_decode($body, true);

        if (!is_array($parsed) || !array_key_exists('features', $parsed)) {
            $this->line("  <fg=red>✗ HTTP {$statusCode} – unexpected response ({$ms}ms):</>");
            $this->line('  ' . substr($body, 0, 300));
            return self::FAILURE;
        }

        $this->line("  <fg=green>✓ HTTP {$statusCode} – connected ({$ms}ms)</>");
        $this->newLine();

        // ── Features ──────────────────────────────────────────────────────────
        $features = $parsed['features'];
        $count    = count($features);
        $this->line("  <fg=cyan>Features loaded:</> {$count}");
        $this->newLine();

        if ($count === 0) {
            $this->line('  <fg=gray>(no features defined in GrowthBook)</>');
        } else {
            foreach ($features as $name => $definition) {
                $defaultValue = data_get($definition, 'defaultValue');
                $ruleCount    = count(data_get($definition, 'rules', []));
                $valueStr     = is_bool($defaultValue)
                    ? ($defaultValue ? '<fg=green>true</>' : '<fg=yellow>false</>')
                    : json_encode($defaultValue);

                $this->line("    <fg=white>{$name}</> | default={$valueStr} | rules={$ruleCount}");
            }
        }

        $this->newLine();

        // ── Optional: evaluate a single feature ───────────────────────────────
        $featureName = $this->option('feature');
        if ($featureName) {
            $userId     = $this->option('user-id');
            $attributes = $userId ? ['id' => (string) $userId] : [];
            $scopeLabel = $userId ? "user #{$userId}" : 'no scope';

            $this->line("  <fg=cyan>Feature eval:</> {$featureName} ({$scopeLabel})");

            try {
                $result = $growthBook->isOn($featureName, $attributes);
                $this->line('  Result: ' . ($result ? '<fg=green>ON</>' : '<fg=yellow>OFF</>'));
            } catch (\Throwable $e) {
                $this->line("  <fg=red>✗ Eval failed: {$e->getMessage()}</>");
            }

            $this->newLine();
        }

        return self::SUCCESS;
    }

    private function fetchUrl(string $url): array
    {
        try {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 10,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_USERAGENT      => 'Questify-API/growthbook-check',
            ]);
            $body   = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error  = curl_errno($ch) ? curl_error($ch) : null;
            curl_close($ch);

            if ($error !== null) {
                return [0, '', $error];
            }

            return [$status, (string) $body, null];
        } catch (\Throwable $e) {
            return [0, '', $e->getMessage()];
        }
    }

    private function maskKey(string $key): string
    {
        if (strlen($key) <= 8) {
            return str_repeat('*', strlen($key));
        }

        return substr($key, 0, 4) . str_repeat('*', strlen($key) - 8) . substr($key, -4);
    }
}
