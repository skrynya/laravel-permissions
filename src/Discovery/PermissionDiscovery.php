<?php

declare(strict_types=1);

namespace Skrynya\Laravel\Permissions\Discovery;

use Illuminate\Contracts\Config\Repository;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;
use Skrynya\Laravel\Permissions\Attributes\Permission;
use Skrynya\Laravel\Permissions\Exceptions\PermissionConfigurationException;

final readonly class PermissionDiscovery
{
    public function __construct(private Repository $config) {}

    /** @return list<Permission> */
    public function discover(): array
    {
        $classes = $this->config->get('permissions.discovery.classes', []);
        $paths = $this->config->get('permissions.discovery.paths', []);

        if (! is_array($classes) || ! array_is_list($classes) || ! is_array($paths)) {
            throw new PermissionConfigurationException('Invalid permission discovery configuration.');
        }

        foreach ($paths as $namespace => $directory) {
            if (! is_string($namespace) || $namespace === '' || ! is_string($directory) || $directory === '') {
                throw new PermissionConfigurationException('Invalid permission discovery namespace or directory.');
            }
            // A Laravel application may not have controllers or other optional directories yet.
            if (! file_exists($directory)) {
                continue;
            }
            $root = realpath($directory);
            if ($root === false || ! is_dir($root)) {
                throw new PermissionConfigurationException('Permission discovery path must be a directory.');
            }

            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                if (! $file->isFile() || $file->isLink() || $file->getExtension() !== 'php') {
                    continue;
                }
                $relative = substr($file->getPathname(), strlen($root) + 1, -4);
                $class = rtrim($namespace, '\\').'\\'.str_replace(DIRECTORY_SEPARATOR, '\\', $relative);
                // Use configured Composer autoloading, not arbitrary require() of files.
                if (class_exists($class)) {
                    $classes[] = $class;
                }
            }
        }

        $permissions = [];
        foreach ($classes as $class) {
            if (! is_string($class) || ! class_exists($class)) {
                throw new PermissionConfigurationException('A configured permission discovery class does not exist.');
            }
            $reflection = new ReflectionClass($class);
            foreach ($reflection->getAttributes(Permission::class) as $attribute) {
                $permission = $attribute->newInstance();
                $permissions[$permission->key()] = $permission;
            }
            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                foreach ($method->getAttributes(Permission::class) as $attribute) {
                    $permission = $attribute->newInstance();
                    $permissions[$permission->key()] = $permission;
                }
            }
        }

        ksort($permissions, SORT_STRING);

        return array_values($permissions);
    }
}
