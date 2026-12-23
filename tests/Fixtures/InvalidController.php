<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Skrynya\Laravel\Permissions\Attributes\Permission;

final class InvalidController
{
    #[Permission('bad permission')]
    public function index(): void {}
}
