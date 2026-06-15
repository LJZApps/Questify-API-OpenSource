<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class PruneSoftDeletedRecords extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'model:prune-soft-deleted {--days=90 : The number of days to keep soft deleted records}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Permanently delete soft deleted records older than a specified number of days';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $days = $this->option('days');
        $threshold = now()->subDays($days);

        $models = [
            \App\Models\Quest::class,
            \App\Models\SubQuest::class,
            \App\Models\QuestCategory::class,
        ];

        foreach ($models as $modelClass) {
            $count = $modelClass::onlyTrashed()
                ->where('deleted_at', '<', $threshold)
                ->forceDelete();

            $this->info("Permanently deleted $count records from " . class_basename($modelClass));
        }

        return 0;
    }
}
