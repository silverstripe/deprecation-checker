<?php

namespace SomeOrg\Module1;

/**
 * @internal
 */
interface InternalInterface
{
}

class LosesInternalInterface
{
}

interface DeepInterface
{
}

/**
 * @internal
 */
class InternalMiddle
{
}

class UnderInternal extends InternalMiddle
{
}

interface EnumInterface
{
}

enum EnumLosesInterface
{
    case One;
}

class ChangesKindBase
{
}

interface ChangesKind
{
}

trait OtherTrait
{
}

trait TraitDropsTrait
{
}

interface CaseInterface
{
}

class CaseChange implements CASEINTERFACE
{
}
