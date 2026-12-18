<?php

namespace SomeOrg\Module1;

interface HierarchyInterface
{
}

interface HierarchyChildInterface
{
}

class HierarchyBase
{
}

class DropsParent
{
}

class DropsInterfaces implements HierarchyInterface
{
}

class ParentWasRemoved
{
}

interface LostInterface
{
}

class LosesInterface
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

class SwitchedParent extends SwitchTarget
{
}

class SwitchTarget
{
}

class ExtendsRemovedImplementer
{
}

interface KeptParentInterface
{
}

interface KeptChildInterface extends KeptParentInterface
{
}

class DropsChildInterface
{
}

class KeepsInterfaceDirectly implements KeptInterface
{
}
