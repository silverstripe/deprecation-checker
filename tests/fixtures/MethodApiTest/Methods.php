<?php

namespace Fixture;

use Countable;
use Traversable;

abstract class Methods
{
    public function __construct(public readonly ?int $promoted = null, protected string $other = 'x')
    {
    }

    final public static function modifiers(): void
    {
    }

    abstract protected function abstractOne();

    public function &byRef(array &$list, string $name = 'a', ...$rest): array
    {
        return $list;
    }

    public function types(?Countable $nullable, int|string $union, Countable&Traversable $both, mixed $mixed, $untyped): static
    {
        return $this;
    }

    public function noReturn($a)
    {
    }
}

function a_function(\Countable $item, &$out = null): ?int
{
    return null;
}
