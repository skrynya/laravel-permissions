<?php

use Skrynya\Laravel\Permissions\Storage\DatabasePermissionStore;

return [
    'discovery' => [
        // Trusted, Composer-autoloadable classes or PSR-4 namespace/directory pairs.
        'classes' => [],
        'paths' => [
            'App\\Http\\Controllers' => app_path('Http/Controllers'),
        ],
    ],
    'store' => DatabasePermissionStore::class,
    'connection' => null,
    'stores' => [
        'global' => [
            'table' => 'permissions',
            'id_generator' => null,
            'timestamps' => true,
        ],
        'organization' => [
            'table' => 'organization_permissions',
            'id_generator' => null,
            'timestamps' => true,
        ],
    ],
    'schedule' => [
        'enabled' => true,
        'cron' => '*/15 * * * *',
        'lock_minutes' => 30,
    ],
];
