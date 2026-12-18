<?php

namespace SomeOrg\Module1;

class PropertyModifiers
{
    public private(set) string $becomesSymmetric = '';

    protected static string $becomesPrivate = '';

    public readonly string $readOnlyToPrivateSet;

    public readonly string $readOnlyGainsProtectedSet;

    public readonly string $readOnlyGainsPrivateSet;

    public string $becomesFinal = '';
}

readonly class ReadOnlyClassProperties
{
    public string $gainsPrivateSet;
}
