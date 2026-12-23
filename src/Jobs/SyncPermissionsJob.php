<?php

declare(strict_types=1);

namespace Skrynya\Laravel\Permissions\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Skrynya\Laravel\Permissions\Services\PermissionSynchronizer;

final class SyncPermissionsJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function __construct(public readonly ?string $databaseConnection = null) {}

    public function handle(PermissionSynchronizer $synchronizer): int
    {
        return $synchronizer->sync($this->databaseConnection);
    }
}
