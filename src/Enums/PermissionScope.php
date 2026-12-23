<?php

declare(strict_types=1);

namespace Skrynya\Laravel\Permissions\Enums;

enum PermissionScope: string
{
    case Global = 'global';
    case Organization = 'organization';
}
