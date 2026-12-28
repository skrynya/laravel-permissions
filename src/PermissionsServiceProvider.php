<?php

declare(strict_types=1);

namespace Skrynya\Laravel\Permissions;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Skrynya\Laravel\Permissions\Commands\CachePermissions;
use Skrynya\Laravel\Permissions\Commands\ClearPermissionCache;
use Skrynya\Laravel\Permissions\Contracts\PermissionStore;
use Skrynya\Laravel\Permissions\Exceptions\PermissionConfigurationException;
use Skrynya\Laravel\Permissions\Jobs\SyncPermissionsJob;
use Skrynya\Laravel\Permissions\Services\PermissionCatalog;

final class PermissionsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/permissions.php', 'permissions');
        $this->app->scoped(PermissionCatalog::class);
        $this->app->bind(PermissionStore::class, function ($app) {
            $class = $app['config']->get('permissions.store');
            if (! is_string($class) || ! is_a($class, PermissionStore::class, true)) {
                throw new PermissionConfigurationException('The permission store must implement PermissionStore.');
            }

            return $app->make($class);
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([CachePermissions::class, ClearPermissionCache::class]);
        }
        $this->publishes([__DIR__.'/../config/permissions.php' => config_path('permissions.php')], 'permissions-config');
        $this->publishesMigrations([__DIR__.'/../database/migrations' => database_path('migrations')], 'permissions-migrations');

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            if (! config('permissions.schedule.enabled')) {
                return;
            }

            // Run synchronously inside the scheduled event so the cache lock covers the work.
            $schedule->call(static fn () => SyncPermissionsJob::dispatchSync())
                ->name('permissions:sync')
                ->cron(config('permissions.schedule.cron'))
                ->withoutOverlapping(config('permissions.schedule.lock_minutes'));
        });
    }
}
