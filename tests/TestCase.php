<?php

namespace Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as BaseTestCase;
use Skrynya\Laravel\Permissions\PermissionsServiceProvider;

abstract class TestCase extends BaseTestCase
{
    protected function getPackageProviders($app): array
    {
        return [PermissionsServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'permissions_test');
        $postgres = getenv('PERMISSIONS_TEST_DB_CONNECTION') === 'pgsql';
        $app['config']->set('database.connections.permissions_test', $postgres ? [
            'driver' => 'pgsql',
            'host' => getenv('PERMISSIONS_TEST_DB_HOST') ?: '127.0.0.1',
            'port' => getenv('PERMISSIONS_TEST_DB_PORT') ?: '5432',
            'database' => getenv('PERMISSIONS_TEST_DB_DATABASE') ?: 'permissions_test',
            'username' => getenv('PERMISSIONS_TEST_DB_USERNAME') ?: 'postgres',
            'password' => getenv('PERMISSIONS_TEST_DB_PASSWORD') ?: '',
            'prefix' => 'perm_'.bin2hex(random_bytes(5)).'_',
            'charset' => 'utf8',
            'search_path' => 'public',
        ] : [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
        ]);
        $app['config']->set('permissions.discovery.paths', []);
        $app['config']->set('permissions.schedule.enabled', false);
    }

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['permissions', 'organization_permissions'] as $name) {
            Schema::create($name, function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('guard_name');
                $table->timestamps();
                $table->string('custom')->nullable();
                $table->unique(['name', 'guard_name']);
            });
        }
    }

    protected function tearDown(): void
    {
        if (getenv('PERMISSIONS_TEST_DB_CONNECTION') === 'pgsql') {
            foreach (['role_has_permissions', 'organization_permissions', 'permissions'] as $name) {
                Schema::dropIfExists($name);
            }
        }

        parent::tearDown();
    }
}
