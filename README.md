# Laravel Permissions

[Українська](README.uk.md)

Discover a Laravel application's declared permissions from repeatable PHP attributes and synchronize the permission catalog automatically. The package **registers permission definitions only**; it never grants access, removes an existing permission, or replaces Laravel authorization policies.

[![Latest Version on Packagist](https://img.shields.io/packagist/v/skrynya/laravel-permissions.svg?style=flat-square)](https://packagist.org/packages/skrynya/laravel-permissions)
[![GitHub Tests Action Status](https://github.com/skrynya/laravel-permissions/actions/workflows/tests.yml/badge.svg)](https://github.com/skrynya/laravel-permissions/actions?query=workflow%3ATests+branch%3Amain)
[![Total Downloads](https://img.shields.io/packagist/dt/skrynya/laravel-permissions.svg?style=flat-square)](https://packagist.org/packages/skrynya/laravel-permissions)
## Requirements

- PHP 8.3+
- Laravel 13
- A unique database constraint on `(name, guard_name)` in each configured permission table

## Installation

After publishing the package to Packagist:

```bash
composer require skrynya/laravel-permissions
php artisan vendor:publish --tag=permissions-config
```

The provider is auto-discovered. If your application already has permission tables (including Skrynya or Spatie-compatible tables), keep those migrations. If you have no global permission table, optionally publish the standalone migration and run it:

```bash
php artisan vendor:publish --tag=permissions-migrations
php artisan migrate
```

The optional migration creates only the global permission catalog, not user, role, organization, or grant tables. Applications using organization permissions must supply the organization catalog, for example using [Laravel Organizations](https://packagist.org/packages/skrynya/laravel-organizations). Do not publish a duplicate migration for an existing table. Configure the table and identifier strategy before migrating; do not change them later without migrating the schema.

## Declare permissions

```php
use Skrynya\Laravel\Permissions\Attributes\Permission;
use Skrynya\Laravel\Permissions\Enums\PermissionScope;

#[Permission('system.settings', scope: PermissionScope::Global)]
final class ItemController
{
    #[Permission('items.view', scope: PermissionScope::Organization)]
    public function index()
    {
        // Enforce access with the application's policy or middleware.
    }

    #[Permission('items.update', scope: PermissionScope::Organization)]
    #[Permission('items.view', scope: PermissionScope::Organization)]
    public function update()
    {
        // Both definitions are registered; authorization is separate.
    }
}
```

The attribute supports classes and public methods (including inherited public methods). It is repeatable. The default scope is `Global` and default guard is `web`; supply `guard: 'api'` for another guard. Names and guards accept 1–255 ASCII characters, starting with a letter or digit, followed by letters, digits, dots, underscores, colons, or hyphens. Definitions are deduplicated by scope, guard, and name. A method or class is never instantiated by the scanner.

By default, discovery looks in `app/Http/Controllers` if present. Configure explicitly listed classes and/or trusted PSR-4 namespace-to-directory mappings in `config/permissions.php`:

```php
'discovery' => [
    'classes' => [
        App\Services\InventoryService::class,
    ],
    'paths' => [
        'App\\Http\\Controllers' => app_path('Http/Controllers'),
        'App\\Policies' => app_path('Policies'),
    ],
],
```

Configure directories containing trusted Composer-autoloadable code. Missing directories are skipped; existing paths that are not directories are rejected. The scanner does not instantiate controllers or require arbitrary files outside its configured autoload mapping. An invalid discovered attribute or missing explicitly configured class stops synchronization before writes.

### Permission sources from external packages

A package or application can implement the `PermissionSource` contract to discover permission definitions from its own trusted metadata, without duplicating PHP permission attributes.

```php
use Skrynya\Laravel\Permissions\Attributes\Permission;
use Skrynya\Laravel\Permissions\Contracts\PermissionSource;
use Skrynya\Laravel\Permissions\Enums\PermissionScope;

final class InventoryPermissionSource implements PermissionSource
{
    public function permissions(): iterable
    {
        yield new Permission('inventory.recount', PermissionScope::Organization);
    }
}
```

Register a source in `permissions.discovery.sources` (a list of class names) or tag it from the contributing service provider:

```php
$this->app->tag(InventoryPermissionSource::class, PermissionSource::class);
```

The container resolves registered sources only during discovery. Their definitions are merged with discovered attributes and deduplicated by scope, guard and name. All definitions must be valid `Permission` objects before the store writes anything. Sources must return definitions only; they must not grant permissions or modify the database themselves.

## Resolve permission names and cache definitions

Use the package facade with a domain and action instead of repeating a complete permission name:

```php
use Skrynya\Laravel\Permissions\Enums\PermissionScope;
use Skrynya\Laravel\Permissions\Facades\Permissions;

Permissions::name('items', 'view'); // items.view (web guard, either discovered scope)
Permissions::name('items', 'view', PermissionScope::Organization);
Permissions::name('items', 'update', PermissionScope::Organization, 'api');
```

Only names discovered from attributes or registered permission sources are returned. Unknown combinations throw `InvalidPermissionException`. The optional scope restricts the lookup; the default guard is `web`. This is a definition lookup, not an authorization check. Keep Laravel policy or permission-grant checks separate. PHP attribute arguments and class constants still require constant expressions, so declare their names as strings or application constants, rather than calling the facade. Permission sources must not call the facade while contributing their own definitions.

The catalog is loaded once per request or job. To avoid scanning trusted source files in subsequent requests, opt in to a persistent Laravel cache store (for example Redis or file):

```php
'catalog_cache' => [
    'enabled' => true,
    'store' => 'redis', // null uses the default configured cache store
    'key' => 'skrynya:permissions:catalog:v1',
    'ttl' => 900, // seconds
],
```

Only definition metadata (name, scope, guard) is cached. User permissions, roles, and grants are never cached by this feature. Synchronization always performs fresh discovery and refreshes the catalog after a successful store operation. Cache errors during ordinary lookup fall back to discovery; a cache write error does not undo successful synchronization. Use a distinct key or cache prefix for each application sharing a cache store.

After deploying updated permission definitions, rebuild or clear the catalog explicitly:

```bash
php artisan permissions:cache
php artisan permissions:clear
```

The first command repopulates the configured cache from trusted definitions; the second clears only the catalog key. Neither command grants permissions or writes permission tables.

## Storage and organization scope

```php
'connection' => null, // Application default connection
'stores' => [
    'global' => [
        'table' => 'permissions',
        'id_generator' => null, // Auto-increment or database-provided ID
        'timestamps' => true,
    ],
    'organization' => [
        'table' => 'organization_permissions',
        'id_generator' => null,
        'timestamps' => true,
    ],
],
```

Both tables use the columns `id`, `name`, `guard_name`, and optionally `created_at`/`updated_at`; each needs a unique index on `(name, guard_name)`. Set `timestamps` to false for tables without them. Other required columns need database defaults or a custom store.

Organization permissions form a shared **catalog of definitions**, not grants. Each organization assigns permissions to its own roles and members independently using Laravel Organizations. Two organizations may assign the same permission differently; even the same user can have different access in each. Global and organizational definitions live in separate tables.

The writer uses the write connection and inserts only missing definitions in a transaction. Concurrent insertions are protected by the unique index. Existing IDs, metadata, timestamps, manual permissions, roles and grants are unchanged. Removing an attribute does not delete its database record; adding a permission does not automatically grant it to existing administrators or organization owners.

### Snowflake / Shortflake identifiers

Use the published shared generator contract `Skrynya\Laravel\IdGenerator\Contracts\IdGenerator` instead of duplicating identifier logic. For Skrynya, with [Laravel Shortflake](https://packagist.org/packages/skrynya/laravel-shortflake) installed, configure **both** stores:

```php
'id_generator' => \Skrynya\Laravel\Shortflake\Identifiers\ShortflakeIdGenerator::class,
```

The optional global migration uses a non-incrementing bigint key when an identifier generator is configured. No private ID generator or state table is created.

### Custom storage

For a custom schema, an ORM-based store, or a permission library that needs cache invalidation, implement `Skrynya\Laravel\Permissions\Contracts\PermissionStore`. Its `addMissing(array $permissions, ?string $connection = null): int` method must preserve existing records and return the number inserted. Set `store` in the config to the implementation class. The default query-builder writer does not fire model events or clear third-party permission caches.

## Automatic synchronization

The package registers a scheduled event named `permissions:sync` by default. It executes `SyncPermissionsJob` synchronously every 15 minutes within a scheduler overlap lock, so the lock covers actual work rather than only queuing. Configure the schedule in `config/permissions.php`:

```php
'schedule' => [
    'enabled' => true,
    'cron' => '*/15 * * * *',
    'lock_minutes' => 30,
],
```

Run the normal Laravel scheduler every minute in your deployment (or run `php artisan schedule:work` during development). A shared lock-capable cache is needed across multiple scheduler instances. The lock expiration must exceed the expected run time. DB uniqueness remains essential. No package-specific Artisan sync command is required.

The job can also be dispatched as a normal queued job for an explicitly asynchronous operation:

```php
use Skrynya\Laravel\Permissions\Jobs\SyncPermissionsJob;

SyncPermissionsJob::dispatch();
```

## Onboarding integration

If the installation flow creates the administrator and owner roles, register definitions **before** assigning those roles their initial permissions. Run the job immediately, using the onboarding transaction's database connection:

```php
use Illuminate\Support\Facades\Bus;
use Skrynya\Laravel\Permissions\Jobs\SyncPermissionsJob;

// Inside your onboarding transaction, after schema creation:
Bus::dispatchNow(new SyncPermissionsJob($connection->getName()));

// Next, assign the intended administrator and owner permissions explicitly.
```

Using immediate dispatch rather than queueing guarantees the definitions are available before grants are assigned. When the host's database connection is the same, a failed onboarding transaction rolls back synchronization as well. The host application is responsible for invoking this integration and for granting appropriate permissions, not this package. For a direct synchronous service call, use `app(PermissionSynchronizer::class)->sync($connection->getName())` with `Skrynya\Laravel\Permissions\Services\PermissionSynchronizer`.

## Tests

```bash
composer install
vendor/bin/pest --fail-on-warning --fail-on-risky --fail-on-deprecation
```

Tests default to a disposable SQLite database. Set `PERMISSIONS_TEST_DB_CONNECTION=pgsql` together with `PERMISSIONS_TEST_DB_HOST`, `PERMISSIONS_TEST_DB_PORT`, `PERMISSIONS_TEST_DB_DATABASE`, `PERMISSIONS_TEST_DB_USERNAME` and `PERMISSIONS_TEST_DB_PASSWORD` to run against a disposable PostgreSQL database. The suite creates isolated, randomly prefixed tables and drops those tables after each test. CI includes PHP 8.3–8.6 and PostgreSQL.

MIT License.
