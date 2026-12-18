<?php

namespace SomeOrg\Module1;

const BECOMES_INTERNAL_CONST = 1;

/**
 * @deprecated Malformed version
 */
const MALFORMED_CONST = 2;

enum CaseChanges
{
    case BecomesInternal;

    /**
     * @deprecated Malformed version
     */
    case MalformedCase;

    #[\Deprecated('Use Kept instead', '1.2.0')]
    case AttributeCase;

    case Kept;
}

enum EnumValues: string
{
    case QuoteOnly = 'a';

    case NumberOnly = 'b';
}

enum NumberValues: int
{
    case Number = 1;
}
