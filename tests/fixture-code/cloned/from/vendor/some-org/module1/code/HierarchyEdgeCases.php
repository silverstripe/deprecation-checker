<?php

namespace SomeOrg\Module1;

/**
 * @internal
 */
interface InternalInterface
{
}

class LosesInternalInterface implements InternalInterface
{
}

interface DeepInterface
{
}

/**
 * @internal
 */
class InternalMiddle implements DeepInterface
{
}

class UnderInternal extends InternalMiddle
{
}

interface EnumInterface
{
}

enum EnumLosesInterface implements EnumInterface
{
    case One;
}

class ChangesKindBase
{
}

class ChangesKind extends ChangesKindBase
{
}

trait OtherTrait
{
}

trait TraitDropsTrait
{
    use OtherTrait;
}

interface CaseInterface
{
}

class CaseChange implements CaseInterface
{
}
