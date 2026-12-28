<?php

declare(strict_types=1);

namespace Skrynya\Laravel\Permissions\Commands;

use Illuminate\Console\Command;
use Skrynya\Laravel\Permissions\Services\PermissionCatalog;

final class ClearPermissionCache extends Command
{
    protected $signature = 'permissions:clear';

    protected $description = 'Clear the discovered permission definition catalog cache';

    public function handle(PermissionCatalog $catalog): int
    {
        $catalog->clear();
        $this->info('Permission definition catalog cleared.');

        return self::SUCCESS;
    }
}
