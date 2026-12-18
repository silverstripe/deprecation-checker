<?php

namespace SomeOrg\Module1;

/**
 * @deprecated 1.2.0 Use Status instead
 */
enum RemovedDeprecatedEnum: string
{
    case One = 'one';
}

enum RemovedEnum
{
    case One;
}

enum Status: string
{
    case Draft = 'draft';

    /**
     * @deprecated 1.2.0 Use Status::Draft instead
     */
    case Removed = 'removed';

    case Gone = 'gone';

    case Changed = 'changed';
}

enum Level: int
{
    case Low = 1;
}

class BecomesEnum
{
}
