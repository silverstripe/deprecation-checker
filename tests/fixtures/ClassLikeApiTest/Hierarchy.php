<?php

namespace Fixture;

interface HasName
{
    public const IFACE_CONST = 1;

    public function getName(): string;

    public function fromInterface(): void;
}

interface ExtendedHasName extends HasName
{
    public function extra(): ?string;
}

trait ParentTrait
{
    public function traitMethod(): int
    {
        return 1;
    }

    public function parentTraitOnly(): void
    {
    }
}

trait Greets
{
    public $traitProp;

    public function greet(): string
    {
        return '';
    }

    public function overridden(): float
    {
        return 1.0;
    }

    private function hiddenTraitMethod(): void
    {
    }
}

trait UsesGreets
{
    use Greets;

    public function greet(): int
    {
        return 1;
    }
}

class ParentClass implements ExtendedHasName
{
    use ParentTrait;

    public const A = 1;

    protected const B = 2;

    private const PRIVATE_CONST = 3;

    public static $publicStatic = [];

    private static array $secret = [];

    private $hiddenProp;

    protected $prop;

    public function getName(): string
    {
        return '';
    }

    public function extra(): ?string
    {
        return null;
    }

    public function fromInterface(): void
    {
    }

    public function overridden(): int
    {
        return 1;
    }

    public function traitMethod(): string
    {
        return '';
    }

    private function privateMethod(): void
    {
    }
}

class Child extends ParentClass
{
    protected const B = 3;

    public function ChildMethod(): void
    {
    }
}

class GrandChild extends Child
{
}

class TraitUser extends ParentClass
{
    use UsesGreets;

    public function overridden(): bool
    {
        return true;
    }
}

class OwnWins extends ParentClass
{
    use Greets;
}
