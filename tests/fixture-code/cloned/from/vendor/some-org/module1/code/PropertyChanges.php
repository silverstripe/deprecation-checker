<?php

namespace SomeOrg\Module1;

use SilverStripe\Core\Config\Configurable;

class PropertyChanges
{
    use Configurable;

    private static string $configLosesStatic = 'a';

    public string $becomesStatic = '';

    public static string $becomesNonStatic = '';

    public string $gainsPrivateSet = '';

    /**
     * @readonly
     */
    public string $losesReadOnlyTag;
}
