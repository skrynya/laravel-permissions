<?php

namespace Tests\Fixtures;

use Skrynya\Laravel\Permissions\Attributes\Permission;
use Skrynya\Laravel\Permissions\Contracts\PermissionSource;
use Skrynya\Laravel\Permissions\Enums\PermissionScope;

final class ExamplePermissionSource implements PermissionSource
{
    public function permissions(): iterable
    {
        yield new Permission('items.view');
        yield new Permission('tasks.execute');
        yield new Permission('tasks.execute', PermissionScope::Organization, 'api');
    }
}
