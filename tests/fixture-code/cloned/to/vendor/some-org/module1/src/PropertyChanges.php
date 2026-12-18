<?php

namespace SomeOrg\Module1;

use SilverStripe\Core\Config\Configurable;

class PropertyChanges
{
    use Configurable;

    protected string $configLosesStatic = 'a';

    public static string $becomesStatic = '';

    public string $becomesNonStatic = '';

    public private(set) string $gainsPrivateSet = '';

    public string $losesReadOnlyTag;
}
