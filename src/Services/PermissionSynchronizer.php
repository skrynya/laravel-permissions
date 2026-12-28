<?php

declare(strict_types=1);

namespace Skrynya\Laravel\Permissions\Services;

use Skrynya\Laravel\Permissions\Contracts\PermissionStore;
use Skrynya\Laravel\Permissions\Discovery\PermissionDiscovery;
use Throwable;

final readonly class PermissionSynchronizer
{
    public function __construct(
        private PermissionDiscovery $discovery,
        private PermissionStore $store,
        private ?PermissionCatalog $catalog = null,
    ) {}

    public function sync(?string $connection = null): int
    {
        // Validate all definitions before starting persistence.
        $definitions = $this->discovery->discover();
        $inserted = $this->store->addMissing($definitions, $connection);
        try {
            $this->catalog?->replace($definitions);
        } catch (Throwable $exception) {
            // A cache outage must not report a successful database synchronization as failed.
            report($exception);
        }

        return $inserted;
    }
}
