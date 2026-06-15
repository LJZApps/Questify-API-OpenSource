<?php

namespace App\Handlers\Sync;

use App\Models\User;
use Carbon\Carbon;

interface SyncHandler
{
    public function getKey(): string;

    public function syncFromClient(User $user, array $data, Carbon $lastSync, Carbon $now, array &$sharedState): void;

    public function fetchFromServer(User $user, Carbon $lastSync, Carbon $now): mixed;

    public function getLastItemTimestamp(): ?Carbon;
}
