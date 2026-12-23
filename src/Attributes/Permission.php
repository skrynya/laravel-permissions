<?php

declare(strict_types=1);

namespace Skrynya\Laravel\Permissions\Attributes;

use Attribute;
use Skrynya\Laravel\Permissions\Enums\PermissionScope;
use Skrynya\Laravel\Permissions\Exceptions\InvalidPermissionException;

#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final readonly class Permission
{
    public function __construct(
        public string $name,
        public PermissionScope $scope = PermissionScope::Global,
        public string $guard = 'web',
    ) {
        foreach (['name' => $name, 'guard' => $guard] as $field => $value) {
            if (preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._:-]{0,254}\z/', $value) !== 1) {
                throw new InvalidPermissionException("Invalid permission {$field}.");
            }
        }
    }

    /**
     * @throws \JsonException
     */
    public function key(): string
    {
        return json_encode([$this->scope->value, $this->guard, $this->name], JSON_THROW_ON_ERROR);
    }
}
