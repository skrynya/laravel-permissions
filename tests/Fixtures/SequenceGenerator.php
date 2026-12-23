<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Skrynya\Laravel\IdGenerator\Contracts\IdGenerator;

final class SequenceGenerator implements IdGenerator
{
    private int $id = 1000000;

    public function next(): int
    {
        return ++$this->id;
    }
}
