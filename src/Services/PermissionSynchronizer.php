<?php

declare(strict_types=1);

namespace Skrynya\Laravel\Permissions\Services;

use Skrynya\Laravel\Permissions\Contracts\PermissionStore;
use Skrynya\Laravel\Permissions\Discovery\PermissionDiscovery;

final readonly class PermissionSynchronizer
{
    public function __construct(
        private PermissionDiscovery $discovery,
        private PermissionStore $store,
    ) {}

    public function sync(?string $connection = null): int
    {
        // Validate all definitions before starting persistence.
        return $this->store->addMissing($this->discovery->discover(), $connection);
    }
}
