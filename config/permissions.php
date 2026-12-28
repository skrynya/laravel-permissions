<?php

use Skrynya\Laravel\Permissions\Storage\DatabasePermissionStore;

return [
    'discovery' => [
        // Trusted, Composer-autoloadable classes or PSR-4 namespace/directory pairs.
        'classes' => [],
        'sources' => [], // Trusted classes implementing PermissionSource.
        'paths' => [
            'App\\Http\\Controllers' => app_path('Http/Controllers'),
        ],
    ],
    // Definition metadata only, not authorization decisions or grants.
    'catalog_cache' => [
        'enabled' => false,
        'store' => null, // Uses the application cache store by default.
        'key' => 'skrynya:permissions:catalog:v1',
        'ttl' => 900, // Seconds.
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
