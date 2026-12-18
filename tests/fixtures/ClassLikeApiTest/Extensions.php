<?php

namespace Fixture;

class Target
{
    public function existing(): void
    {
    }
}

class Ext
{
    private static array $db = [];

    public function existing(): string
    {
        return '';
    }

    public function added(int $value): void
    {
    }
}

class SubTarget extends Target
{
}
