<?php

namespace SomeOrg\Module1;

/**
 * @internal
 */
const BECOMES_INTERNAL_CONST = 1;

enum CaseChanges
{
    /**
     * @internal
     */
    case BecomesInternal;

    case Kept;
}

enum EnumValues: string
{
    case QuoteOnly = "a";

    case NumberOnly = 'b';
}

enum NumberValues: int
{
    case Number = 0x1;
}
