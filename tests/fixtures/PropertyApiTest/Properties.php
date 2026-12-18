<?php

namespace Fixture;

class Properties
{
    public int|string $union = 5;

    public $untyped;

    public ?self $nullable = null;

    public readonly array $readonlyProp;

    protected static $first = 'a', $second = 'b';

    private static array $config = ['x' => 1];

    public function __construct(public int $promoted = 3)
    {
    }
}
