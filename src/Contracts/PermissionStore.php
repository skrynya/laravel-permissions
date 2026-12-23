<?php

declare(strict_types=1);

namespace Skrynya\Laravel\Permissions\Contracts;

use Skrynya\Laravel\Permissions\Attributes\Permission;

interface PermissionStore
{
    /**
     * Add missing definitions without updating or removing existing records or grants.
     *
     * @param  list<Permission>  $permissions
     * @return int Number of inserted definitions
     */
    public function addMissing(array $permissions, ?string $connection = null): int;
}
