<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Skrynya\Laravel\Permissions\Attributes\Permission;
use Skrynya\Laravel\Permissions\Contracts\PermissionSource;
use Skrynya\Laravel\Permissions\Enums\PermissionScope;
use Skrynya\Laravel\Permissions\Exceptions\InvalidPermissionException;
use Skrynya\Laravel\Permissions\Facades\Permissions;
use Skrynya\Laravel\Permissions\Services\PermissionSynchronizer;
use Tests\Fixtures\Controllers\ItemController;
use Tests\Fixtures\ExamplePermissionSource;

function countingPermissionSource(): object
{
    $source = new class implements PermissionSource
    {
        public int $calls = 0;

        public string $domain = 'inventory';

        public function permissions(): iterable
        {
            $this->calls++;

            yield new Permission($this->domain.'.view', PermissionScope::Organization);
        }
    };
    app()->instance('permissions.counting-source', $source);
    app()->tag('permissions.counting-source', PermissionSource::class);

    return $source;
}

function enableCatalogCache(): void
{
    config([
        'permissions.catalog_cache.enabled' => true,
        'permissions.catalog_cache.store' => 'array',
        'permissions.catalog_cache.key' => 'permissions-test-catalog',
        'permissions.catalog_cache.ttl' => 60,
    ]);
}

it('resolves exact registered names from discovery without reading or granting database permissions', function () {
    config(['permissions.discovery.classes' => [ItemController::class], 'permissions.discovery.sources' => [ExamplePermissionSource::class]]);
    DB::enableQueryLog();
    DB::flushQueryLog();
    try {
        expect(Permissions::name('items', 'view'))->toBe('items.view')
            ->and(Permissions::name('items', 'view', PermissionScope::Organization))->toBe('items.view')
            ->and(Permissions::name('items', 'view', PermissionScope::Global))->toBe('items.view')
            ->and(Permissions::name('items', 'update', PermissionScope::Organization, 'api'))->toBe('items.update')
            ->and(Permissions::name('tasks', 'execute', PermissionScope::Organization, 'api'))->toBe('tasks.execute')
            ->and(Permissions::definitions())->toHaveCount(6);
        expect(fn () => Permissions::name('items', 'update'))->toThrow(InvalidPermissionException::class);
        expect(fn () => Permissions::name('system', 'settings', PermissionScope::Organization))->toThrow(InvalidPermissionException::class);
        expect(fn () => Permissions::name('items', 'delete'))->toThrow(InvalidPermissionException::class);
        expect(fn () => Permissions::name('', 'view'))->toThrow(InvalidPermissionException::class);
        expect(DB::getQueryLog())->toHaveCount(0);
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
    $this->assertDatabaseCount('permissions', 0);
    $this->assertDatabaseCount('organization_permissions', 0);
});

it('discovers only once per request or job when persistent caching is disabled', function () {
    $source = countingPermissionSource();
    expect(Permissions::name('inventory', 'view'))->toBe('inventory.view')
        ->and(Permissions::name('inventory', 'view'))->toBe('inventory.view')
        ->and($source->calls)->toBe(1);

    app()->forgetScopedInstances();
    expect(Permissions::name('inventory', 'view'))->toBe('inventory.view')
        ->and($source->calls)->toBe(2);
});

it('reuses cached definitions across lifecycles and expires them after the configured TTL', function () {
    enableCatalogCache();
    $source = countingPermissionSource();
    expect(Permissions::name('inventory', 'view'))->toBe('inventory.view')
        ->and($source->calls)->toBe(1);
    expect(Cache::store('array')->get('permissions-test-catalog'))->toBe([
        ['name' => 'inventory.view', 'scope' => 'organization', 'guard' => 'web'],
    ]);

    app()->forgetScopedInstances();
    expect(Permissions::name('inventory', 'view'))->toBe('inventory.view')
        ->and($source->calls)->toBe(1);

    $this->travel(61)->seconds();
    app()->forgetScopedInstances();
    expect(Permissions::name('inventory', 'view'))->toBe('inventory.view')
        ->and($source->calls)->toBe(2);
    $this->travelBack();
});

it('discovers fresh definitions during synchronization and updates the cache', function () {
    enableCatalogCache();
    $source = countingPermissionSource();
    expect(Permissions::name('inventory', 'view'))->toBe('inventory.view');
    $source->domain = 'warehouse';
    expect(app(PermissionSynchronizer::class)->sync())->toBe(1)
        ->and($source->calls)->toBe(2);
    $this->assertDatabaseHas('organization_permissions', ['name' => 'warehouse.view']);
    $this->assertDatabaseMissing('organization_permissions', ['name' => 'inventory.view']);

    app()->forgetScopedInstances();
    expect(Permissions::name('warehouse', 'view'))->toBe('warehouse.view')
        ->and($source->calls)->toBe(2);
    expect(fn () => Permissions::name('inventory', 'view'))->toThrow(InvalidPermissionException::class);
});

it('rebuilds and clears only the catalog cache through artisan, and repairs malformed cached definitions', function () {
    enableCatalogCache();
    $source = countingPermissionSource();
    $cache = Cache::store('array');
    $cache->put('unrelated', 'keep', 60);
    $cache->put('permissions-test-catalog', [['name' => 'broken', 'scope' => 'invalid', 'guard' => 'web']], 60);

    expect(Permissions::name('inventory', 'view'))->toBe('inventory.view')
        ->and($source->calls)->toBe(1);
    $source->domain = 'warehouse';
    $this->artisan('permissions:cache')->expectsOutput('Cached 1 permission definitions.')->assertSuccessful();
    expect(Permissions::name('warehouse', 'view'))->toBe('warehouse.view')
        ->and($source->calls)->toBe(2);
    $this->artisan('permissions:clear')->expectsOutput('Permission definition catalog cleared.')->assertSuccessful();
    expect($cache->get('permissions-test-catalog'))->toBeNull()
        ->and($cache->get('unrelated'))->toBe('keep');
    expect(Permissions::name('warehouse', 'view'))->toBe('warehouse.view')
        ->and($source->calls)->toBe(3);
});
