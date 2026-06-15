<?php

namespace App\Console\Commands;

use App\Support\FeatureRolloutConfig;
use Illuminate\Console\Command;
use Laravel\Pennant\Feature;

class SyncFeatureFlags extends Command
{
    protected $signature = 'feature-flags:sync
                            {--dry-run : Show which features would be purged without actually purging}';

    protected $description = 'Purge Pennant cache for features whose YAML config has changed (global_enabled or rollout_percentage)';

    public function handle(FeatureRolloutConfig $featureRolloutConfig): int
    {
        $features = $featureRolloutConfig->all();
        $dryRun = $this->option('dry-run');
        $purged = [];

        foreach ($features as $featureName => $settings) {
            $shouldPurge = $this->shouldPurge($featureName, $settings);

            if (!$shouldPurge) {
                $this->line("  <fg=gray>skip</>  {$featureName}");
                continue;
            }

            $purged[] = $featureName;

            if ($dryRun) {
                $this->line("  <fg=yellow>would purge</>  {$featureName}");
                continue;
            }

            Feature::purge($featureName);
            $this->line("  <fg=green>purged</>  {$featureName}");
        }

        if ($dryRun) {
            $this->newLine();
            $this->info(count($purged) . ' feature(s) would be purged (dry-run, no changes made).');
            return self::SUCCESS;
        }

        $this->newLine();
        $this->info(count($purged) . ' feature(s) purged.');

        return self::SUCCESS;
    }

    /**
     * Determine whether a feature's Pennant cache should be purged.
     *
     * Features with global_enabled set (true/false) are deterministic — purge always safe.
     * Features using rollout_percentage (global_enabled === null) should also be purged
     * when the percentage changes, otherwise cached users keep the old bucket result.
     *
     * We store a snapshot of the current config in the cache and compare on each run.
     */
    private function shouldPurge(string $featureName, array $settings): bool
    {
        $cacheKey = "feature_flags_sync_snapshot.{$featureName}";

        $snapshot = [
            'global_enabled' => $settings['global_enabled'],
            'rollout_percentage' => $settings['rollout_percentage'],
        ];

        $previous = cache()->get($cacheKey);

        if ($previous === null) {
            // First run — store snapshot, nothing to purge yet
            cache()->forever($cacheKey, $snapshot);
            return false;
        }

        if ($previous === $snapshot) {
            return false;
        }

        // Config changed — update snapshot and signal purge
        cache()->forever($cacheKey, $snapshot);
        return true;
    }
}
