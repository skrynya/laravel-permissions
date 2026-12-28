<?php

declare(strict_types=1);

namespace Skrynya\Laravel\Permissions\Facades;

use Illuminate\Support\Facades\Facade;
use Skrynya\Laravel\Permissions\Attributes\Permission;
use Skrynya\Laravel\Permissions\Enums\PermissionScope;
use Skrynya\Laravel\Permissions\Services\PermissionCatalog;

/**
 * @method static string name(string $domain, string $action, ?PermissionScope $scope = null, string $guard = 'web')
 * @method static list<Permission> definitions()
 * @method static int refresh()
 * @method static void clear()
 *
 * @see PermissionCatalog
 */
final class Permissions extends Facade
{
    // Resolve the scoped catalog in each request/job, including long-lived workers.
    protected static $cached = false;

    protected static function getFacadeAccessor(): string
    {
        return PermissionCatalog::class;
    }
}
