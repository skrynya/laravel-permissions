<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Skrynya\Laravel\Permissions\Attributes\Permission;
use Skrynya\Laravel\Permissions\Contracts\PermissionSource;
use Skrynya\Laravel\Permissions\Discovery\PermissionDiscovery;
use Skrynya\Laravel\Permissions\Exceptions\InvalidPermissionException;
use Skrynya\Laravel\Permissions\Exceptions\PermissionConfigurationException;
use Skrynya\Laravel\Permissions\Exceptions\PermissionSynchronizationException;
use Skrynya\Laravel\Permissions\Jobs\SyncPermissionsJob;
use Skrynya\Laravel\Permissions\Services\PermissionSynchronizer;
use Tests\Fixtures\Controllers\ItemController;
use Tests\Fixtures\ExamplePermissionSource;
use Tests\Fixtures\InvalidController;
use Tests\Fixtures\SequenceGenerator;

it('discovers repeatable class and method attributes and deduplicates by scope and guard', function () {
    config(['permissions.discovery.classes' => [ItemController::class, ItemController::class]]);
    $definitions = app(PermissionDiscovery::class)->discover();
    expect($definitions)->toHaveCount(4);
    expect(array_map(fn ($p) => $p->key(), $definitions))->toBe(array_values(array_unique(array_map(fn ($p) => $p->key(), $definitions))));
});

it('discovers classes from a configured PSR-4 directory', function () {
    config(['permissions.discovery.paths' => ['Tests\\Fixtures\\Controllers' => __DIR__.'/../Fixtures/Controllers']]);
    expect(app(PermissionDiscovery::class)->discover())->toHaveCount(4);
});

it('adds global and organization permissions without changing existing records', function () {
    config(['permissions.discovery.classes' => [ItemController::class]]);
    DB::table('permissions')->insert(['name' => 'items.view', 'guard_name' => 'web', 'custom' => 'keep', 'created_at' => '2020-01-01 00:00:00']);
    DB::table('organization_permissions')->insert(['name' => 'manual.permission', 'guard_name' => 'web']);
    expect(app(PermissionSynchronizer::class)->sync())->toBe(3);
    expect(app(PermissionSynchronizer::class)->sync())->toBe(0);
    $this->assertDatabaseHas('permissions', ['name' => 'items.view', 'custom' => 'keep', 'created_at' => '2020-01-01 00:00:00']);
    $this->assertDatabaseHas('permissions', ['name' => 'system.settings', 'guard_name' => 'web']);
    $this->assertDatabaseHas('organization_permissions', ['name' => 'items.view', 'guard_name' => 'web']);
    $this->assertDatabaseHas('organization_permissions', ['name' => 'items.update', 'guard_name' => 'api']);
    $this->assertDatabaseHas('organization_permissions', ['name' => 'manual.permission', 'guard_name' => 'web']);
    $this->assertDatabaseCount('permissions', 2);
    $this->assertDatabaseCount('organization_permissions', 3);
});

it('can run the job synchronously as part of an onboarding transaction', function () {
    config(['permissions.discovery.classes' => [ItemController::class]]);
    DB::beginTransaction();
    Bus::dispatchNow(new SyncPermissionsJob('permissions_test'));
    $this->assertDatabaseCount('permissions', 2);
    $this->assertDatabaseCount('organization_permissions', 2);
    DB::rollBack();
    $this->assertDatabaseCount('permissions', 0);
    $this->assertDatabaseCount('organization_permissions', 0);
});

it('does not persist anything if a declaration is invalid', function () {
    config(['permissions.discovery.classes' => [ItemController::class, InvalidController::class]]);
    expect(fn () => app(PermissionSynchronizer::class)->sync())->toThrow(InvalidPermissionException::class);
    $this->assertDatabaseCount('permissions', 0);
});

it('rolls back all permission inserts when a later scope fails', function () {
    config(['permissions.discovery.classes' => [ItemController::class]]);
    Schema::drop('organization_permissions');
    expect(fn () => app(PermissionSynchronizer::class)->sync())->toThrow(QueryException::class);
    $this->assertDatabaseCount('permissions', 0);
});

it('uses the configured generator and rejects shared target tables', function () {
    $this->app->singleton(SequenceGenerator::class);
    config([
        'permissions.discovery.classes' => [ItemController::class],
        'permissions.stores.global.id_generator' => SequenceGenerator::class,
        'permissions.stores.organization.id_generator' => SequenceGenerator::class,
    ]);
    expect(app(PermissionSynchronizer::class)->sync())->toBe(4);
    expect(DB::table('permissions')->min('id'))->toBeGreaterThan(1000000);
    expect(DB::table('organization_permissions')->min('id'))->toBeGreaterThan(1000000);
    config(['permissions.stores.organization.table' => 'permissions']);
    expect(fn () => app(PermissionSynchronizer::class)->sync())->toThrow(PermissionConfigurationException::class);
});

it('skips storage entirely for an empty catalog', function () {
    Schema::drop('permissions');
    Schema::drop('organization_permissions');
    expect(app(PermissionSynchronizer::class)->sync())->toBe(0);
});

it('registers a locked scheduled job with the configured interval and runs it', function () {
    config([
        'permissions.discovery.classes' => [ItemController::class],
        'permissions.schedule.enabled' => true,
        'permissions.schedule.cron' => '*/15 * * * *',
        'permissions.schedule.lock_minutes' => 30,
    ]);
    $this->app->forgetInstance(Schedule::class);
    $events = array_values(array_filter(app(Schedule::class)->events(), fn ($event) => $event->description === 'permissions:sync'));
    expect($events)->toHaveCount(1);
    expect($events[0]->expression)->toBe('*/15 * * * *');
    expect($events[0]->withoutOverlapping)->toBeTrue();
    expect($events[0]->expiresAt)->toBe(30);
    $events[0]->run($this->app);
    $this->assertDatabaseCount('permissions', 2);
    $this->assertDatabaseCount('organization_permissions', 2);
});

it('does not register a scheduler event when disabled', function () {
    $this->app->forgetInstance(Schedule::class);
    expect(array_values(array_filter(app(Schedule::class)->events(), fn ($event) => $event->description === 'permissions:sync')))->toBe([]);
});

it('does not mistake an unrelated primary key collision for successful registration', function () {
    config([
        'permissions.discovery.classes' => [ItemController::class],
        'permissions.stores.global.id_generator' => SequenceGenerator::class,
    ]);
    DB::table('permissions')->insert(['id' => 1000001, 'name' => 'manual', 'guard_name' => 'web']);
    expect(fn () => app(PermissionSynchronizer::class)->sync())->toThrow(PermissionSynchronizationException::class);
    $this->assertDatabaseCount('permissions', 1);
    $this->assertDatabaseHas('permissions', ['id' => 1000001, 'name' => 'manual']);
    $this->assertDatabaseCount('organization_permissions', 0);
});

it('preserves existing grant links and does not create new grants', function () {
    config(['permissions.discovery.classes' => [ItemController::class]]);
    Schema::create('role_has_permissions', function (Blueprint $table): void {
        $table->unsignedBigInteger('role_id');
        $table->foreignId('permission_id')->constrained('permissions');
    });
    $id = DB::table('permissions')->insertGetId(['name' => 'items.view', 'guard_name' => 'web']);
    DB::table('role_has_permissions')->insert(['role_id' => 42, 'permission_id' => $id]);

    app(PermissionSynchronizer::class)->sync();
    $this->assertDatabaseCount('role_has_permissions', 1);
    $this->assertDatabaseHas('role_has_permissions', ['role_id' => 42, 'permission_id' => $id]);
});

it('supports the optional standalone migration with externally generated IDs', function () {
    Schema::drop('permissions');
    $this->app->singleton(SequenceGenerator::class);
    config([
        'permissions.discovery.classes' => [ItemController::class],
        'permissions.stores.global.id_generator' => SequenceGenerator::class,
    ]);
    $migration = require __DIR__.'/../../database/migrations/0001_01_01_000036_create_permissions_table.php';
    $migration->up();
    expect(app(PermissionSynchronizer::class)->sync())->toBe(4);
    expect(DB::table('permissions')->min('id'))->toBeGreaterThan(1000000);
    $migration->down();
    expect(Schema::hasTable('permissions'))->toBeFalse();
});

it('skips missing discovery directories without losing configured classes', function () {
    config([
        'permissions.discovery.paths' => ['Tests\\Fixtures\\Missing' => __DIR__.'/../Fixtures/Missing'],
        'permissions.discovery.classes' => [ItemController::class],
    ]);
    expect(app(PermissionDiscovery::class)->discover())->toHaveCount(4);
});

it('rejects a discovery path that is an existing file', function () {
    config(['permissions.discovery.paths' => ['Tests\\Fixtures' => __FILE__]]);
    expect(fn () => app(PermissionDiscovery::class)->discover())->toThrow(PermissionConfigurationException::class);
});

it('merges configurable and container-tagged permission sources with attributes by scope and guard', function () {
    config([
        'permissions.discovery.classes' => [ItemController::class],
        'permissions.discovery.sources' => [ExamplePermissionSource::class],
    ]);
    app()->tag(ExamplePermissionSource::class, PermissionSource::class);

    $definitions = app(PermissionDiscovery::class)->discover();
    expect($definitions)->toHaveCount(6);
    expect(app(PermissionSynchronizer::class)->sync())->toBe(6)
        ->and(app(PermissionSynchronizer::class)->sync())->toBe(0);
    $this->assertDatabaseHas('permissions', ['name' => 'tasks.execute', 'guard_name' => 'web']);
    $this->assertDatabaseHas('organization_permissions', ['name' => 'tasks.execute', 'guard_name' => 'api']);
});

it('rejects invalid configured sources and invalid returned definitions before any writes', function () {
    config(['permissions.discovery.classes' => [ItemController::class], 'permissions.discovery.sources' => [stdClass::class]]);
    expect(fn () => app(PermissionSynchronizer::class)->sync())->toThrow(PermissionConfigurationException::class);
    $this->assertDatabaseCount('permissions', 0);

    config(['permissions.discovery.sources' => []]);
    app()->instance('invalid.permission.source', new class implements PermissionSource
    {
        public function permissions(): iterable
        {
            yield new Permission('valid.but.not.persisted');
            yield 'not a permission';
        }
    });
    app()->tag('invalid.permission.source', PermissionSource::class);
    expect(fn () => app(PermissionSynchronizer::class)->sync())->toThrow(PermissionConfigurationException::class);
    $this->assertDatabaseCount('permissions', 0);
    $this->assertDatabaseCount('organization_permissions', 0);
});
