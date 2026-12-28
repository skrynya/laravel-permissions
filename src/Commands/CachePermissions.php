<?php

declare(strict_types=1);

namespace Skrynya\Laravel\Permissions\Commands;

use Illuminate\Console\Command;
use Skrynya\Laravel\Permissions\Services\PermissionCatalog;

final class CachePermissions extends Command
{
    protected $signature = 'permissions:cache';

    protected $description = 'Rebuild the discovered permission definition catalog cache';

    public function handle(PermissionCatalog $catalog): int
    {
        if (! config('permissions.catalog_cache.enabled', false)) {
            $this->error('Permission catalog caching is disabled.');

            return self::FAILURE;
        }
        $count = $catalog->refresh();
        $this->info("Cached {$count} permission definitions.");

        return self::SUCCESS;
    }
}
