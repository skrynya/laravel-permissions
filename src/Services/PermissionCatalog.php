<?php

declare(strict_types=1);

namespace Skrynya\Laravel\Permissions\Services;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Skrynya\Laravel\Permissions\Attributes\Permission;
use Skrynya\Laravel\Permissions\Discovery\PermissionDiscovery;
use Skrynya\Laravel\Permissions\Enums\PermissionScope;
use Skrynya\Laravel\Permissions\Exceptions\InvalidPermissionException;
use Skrynya\Laravel\Permissions\Exceptions\PermissionConfigurationException;
use Throwable;

/** A read-only catalog of definitions, never of user or role grants. */
final class PermissionCatalog
{
    /** @var list<Permission>|null */
    private ?array $definitions = null;

    /** @var array<string, array<string, array<string, true>>> */
    private array $index = [];

    private bool $loading = false;

    public function __construct(
        private readonly PermissionDiscovery $discovery,
        private readonly CacheFactory $cache,
        private readonly Config $config,
    ) {}

    public function name(string $domain, string $action, ?PermissionScope $scope = null, string $guard = 'web'): string
    {
        $name = $domain.'.'.$action;
        if ($domain === '' || $action === '') {
            throw new InvalidPermissionException('Permission domain and action must not be empty.');
        }
        $this->definitions();
        $scopes = $this->index[$guard][$name] ?? [];
        if ($scope === null ? $scopes === [] : ! isset($scopes[$scope->value])) {
            throw new InvalidPermissionException("Unknown permission definition: {$name}.");
        }

        return $name;
    }

    /** @return list<Permission> */
    public function definitions(): array
    {
        if ($this->loading) {
            throw new PermissionConfigurationException('Permission sources must not resolve names during permission discovery.');
        }
        if ($this->definitions !== null) {
            return $this->definitions;
        }
        $this->loading = true;
        try {
            $settings = $this->settings();
            if ($settings !== null) {
                try {
                    $cached = $this->decode($this->cache->store($settings['store'])->get($settings['key']));
                    if ($cached !== null) {
                        return $this->remember($cached);
                    }
                } catch (Throwable $exception) {
                    report($exception);
                }
            }

            $definitions = $this->remember($this->discovery->discover());
            try {
                $this->persist($definitions, $settings);
            } catch (Throwable $exception) {
                // An unavailable cache must not stop definition discovery.
                report($exception);
            }

            return $definitions;
        } finally {
            $this->loading = false;
        }
    }

    /** Refresh from already-discovered definitions, e.g. after synchronization.
     * @param  list<Permission>  $definitions
     */
    public function replace(array $definitions): void
    {
        $this->remember($definitions);
        $this->persist($definitions, $this->settings());
    }

    /** Rebuild from trusted sources, bypassing both request and persistent cache. */
    public function refresh(): int
    {
        if ($this->loading) {
            throw new PermissionConfigurationException('Cannot refresh permissions during permission discovery.');
        }
        $this->loading = true;
        try {
            $definitions = $this->discovery->discover();
            $this->replace($definitions);

            return count($definitions);
        } finally {
            $this->loading = false;
        }
    }

    public function clear(): void
    {
        $this->definitions = null;
        $this->index = [];
        $settings = $this->settings(enabledOnly: false);
        if ($settings !== null) {
            $this->cache->store($settings['store'])->forget($settings['key']);
        }
    }

    /** @param list<Permission> $definitions
     * @return list<Permission>
     */
    private function remember(array $definitions): array
    {
        $this->index = [];
        foreach ($definitions as $permission) {
            $this->index[$permission->guard][$permission->name][$permission->scope->value] = true;
        }

        return $this->definitions = $definitions;
    }

    /** @return array{store: ?string,key: string,ttl: int}|null */
    private function settings(bool $enabledOnly = true): ?array
    {
        $enabled = $this->config->get('permissions.catalog_cache.enabled', false);
        if (! is_bool($enabled)) {
            throw new PermissionConfigurationException('Invalid permission catalog cache setting.');
        }
        if ($enabledOnly && ! $enabled) {
            return null;
        }
        $store = $this->config->get('permissions.catalog_cache.store');
        $key = $this->config->get('permissions.catalog_cache.key', 'skrynya:permissions:catalog:v1');
        $ttl = $this->config->get('permissions.catalog_cache.ttl', 900);
        if (($store !== null && (! is_string($store) || $store === '')) || ! is_string($key) || $key === '' || ! is_int($ttl) || $ttl <= 0) {
            throw new PermissionConfigurationException('Invalid permission catalog cache store, key or TTL.');
        }

        return ['store' => $store, 'key' => $key, 'ttl' => $ttl];
    }

    /** @param list<Permission> $definitions
     * @param  array{store: ?string,key: string,ttl: int}|null  $settings
     */
    private function persist(array $definitions, ?array $settings): void
    {
        if ($settings === null) {
            return;
        }
        $payload = array_map(static fn (Permission $permission) => [
            'name' => $permission->name,
            'scope' => $permission->scope->value,
            'guard' => $permission->guard,
        ], $definitions);
        if (! $this->cache->store($settings['store'])->put($settings['key'], $payload, $settings['ttl'])) {
            throw new PermissionConfigurationException('Permission catalog cache could not be written.');
        }
    }

    /** @return list<Permission>|null */
    private function decode(mixed $payload): ?array
    {
        if (! is_array($payload) || ! array_is_list($payload)) {
            return null;
        }
        $definitions = [];
        foreach ($payload as $row) {
            if (! is_array($row) || ! is_string($row['name'] ?? null) || ! is_string($row['guard'] ?? null)
                || ! is_string($row['scope'] ?? null) || ($scope = PermissionScope::tryFrom($row['scope'])) === null) {
                return null;
            }
            try {
                $permission = new Permission($row['name'], $scope, $row['guard']);
            } catch (InvalidPermissionException) {
                return null;
            }
            $definitions[$permission->key()] = $permission;
        }

        ksort($definitions, SORT_STRING);

        return array_values($definitions);
    }
}
