<?php

namespace SomeOrg\Module1;

enum Status: string
{
    case Draft = 'draft';

    case Changed = 'modified';
}

enum Level: string
{
    case Low = 'low';
}

enum BecomesEnum
{
    case One;
}
