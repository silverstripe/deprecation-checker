<?php

namespace SomeOrg\Module1;

interface HierarchyInterface
{
}

interface HierarchyChildInterface extends HierarchyInterface
{
}

class HierarchyBase
{
}

/**
 * @deprecated 1.2.0 No longer needed
 */
class HierarchyRemovedBase
{
}

class DropsParent extends HierarchyBase
{
}

class DropsInterfaces implements \Countable, HierarchyInterface
{
}

class ParentWasRemoved extends HierarchyRemovedBase
{
}

interface LostInterface
{
}

class LosesInterface implements LostInterface
{
}

class InheritsLoss extends LosesInterface
{
}

interface KeptInterface
{
}

class KeptGrandparent
{
}

class KeepsInterfaceParent extends KeptGrandparent implements KeptInterface
{
}

class SwitchedParent extends KeepsInterfaceParent
{
}

class SwitchTarget
{
}

/**
 * @deprecated 1.2.0 Removed with its interface
 */
class RemovedImplementer implements \IteratorAggregate
{
}

class ExtendsRemovedImplementer extends RemovedImplementer
{
}

interface KeptParentInterface
{
}

interface KeptChildInterface extends KeptParentInterface
{
}

class DropsChildInterface implements KeptChildInterface
{
}

class KeepsInterfaceDirectly extends KeepsInterfaceParent implements KeptInterface
{
}
