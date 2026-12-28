<?php

declare(strict_types=1);

namespace Skrynya\Laravel\Permissions\Contracts;

use Skrynya\Laravel\Permissions\Attributes\Permission;

interface PermissionSource
{
    /**
     * Enumerate definitions from trusted application or package metadata.
     *
     * @return iterable<Permission>
     */
    public function permissions(): iterable;
}
