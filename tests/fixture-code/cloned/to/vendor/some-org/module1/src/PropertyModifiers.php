<?php

namespace SomeOrg\Module1;

class PropertyModifiers
{
    public string $becomesSymmetric = '';

    private static string $becomesPrivate = '';

    public private(set) string $readOnlyToPrivateSet;

    public protected(set) readonly string $readOnlyGainsProtectedSet;

    public private(set) readonly string $readOnlyGainsPrivateSet;

    final public string $becomesFinal = '';
}

readonly class ReadOnlyClassProperties
{
    public private(set) string $gainsPrivateSet;
}
