<?php

declare(strict_types=1);

namespace Skrynya\Laravel\Permissions\Storage;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\DatabaseManager;
use Skrynya\Laravel\IdGenerator\Contracts\IdGenerator;
use Skrynya\Laravel\Permissions\Contracts\PermissionStore;
use Skrynya\Laravel\Permissions\Exceptions\PermissionConfigurationException;
use Skrynya\Laravel\Permissions\Exceptions\PermissionSynchronizationException;

final readonly class DatabasePermissionStore implements PermissionStore
{
    public function __construct(
        private DatabaseManager $database,
        private Repository $config,
        private Container $container,
    ) {}

    public function addMissing(array $permissions, ?string $connection = null): int
    {
        if ($permissions === []) {
            return 0;
        }

        $connection = $this->database->connection($connection ?? $this->config->get('permissions.connection'));
        $targets = [];
        foreach ($permissions as $permission) {
            $scope = $permission->scope->value;
            if (isset($targets[$scope])) {
                continue;
            }

            $target = $this->config->get("permissions.stores.{$scope}");
            if (! is_array($target) || ! is_string($target['table'] ?? null)
                || $target['table'] === '' || ! is_bool($target['timestamps'] ?? null)) {
                throw new PermissionConfigurationException("Missing or invalid permission store for {$scope}.");
            }
            $generator = $target['id_generator'] ?? null;
            if ($generator !== null) {
                if (! is_string($generator) || ! is_a($generator, IdGenerator::class, true)) {
                    throw new PermissionConfigurationException('The permission ID generator must implement IdGenerator.');
                }
                $generator = $this->container->make($generator);
            }
            $targets[$scope] = [$target, $generator];
        }
        $globalTable = $this->config->get('permissions.stores.global.table');
        $organizationTable = $this->config->get('permissions.stores.organization.table');
        if (is_string($globalTable) && $globalTable === $organizationTable) {
            throw new PermissionConfigurationException('Global and organization permissions require separate tables.');
        }

        return $connection->transaction(function () use ($connection, $permissions, $targets): int {
            $inserted = 0;
            foreach ($permissions as $permission) {
                [$target, $generator] = $targets[$permission->scope->value];
                $identity = ['name' => $permission->name, 'guard_name' => $permission->guard];
                $query = $connection->table($target['table'])->useWritePdo();
                if ((clone $query)->where($identity)->exists()) {
                    continue;
                }
                $row = $identity;
                if ($generator !== null) {
                    $row['id'] = $generator->next();
                }
                if ($target['timestamps']) {
                    $row['created_at'] = $row['updated_at'] = now();
                }

                // Unique (name, guard_name) protects concurrent synchronizations.
                // Check for the intended row so other ignored conflicts cannot hide errors.
                $count = $query->insertOrIgnore($row);
                if ($count === 0 && ! (clone $query)->where($identity)->exists()) {
                    throw new PermissionSynchronizationException('The permission could not be inserted.');
                }
                $inserted += $count;
            }

            return $inserted;
        });
    }
}
