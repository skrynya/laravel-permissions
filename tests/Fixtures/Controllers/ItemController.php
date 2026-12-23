<?php

declare(strict_types=1);

namespace Tests\Fixtures\Controllers;

use Skrynya\Laravel\Permissions\Attributes\Permission;
use Skrynya\Laravel\Permissions\Enums\PermissionScope;

#[Permission('system.settings')]
final class ItemController
{
    #[Permission('items.view', scope: PermissionScope::Organization)]
    #[Permission('items.view', scope: PermissionScope::Organization)]
    #[Permission('items.update', scope: PermissionScope::Organization, guard: 'api')]
    public function index(): void {}

    #[Permission('items.view')]
    public function show(): void {}
}
