<?php

namespace SomeOrg\Module1;

use SomeOrg\Module1\Old\Widget;

class TypeChanges
{
    public function implicitNullable(SomeInterface $param = null)
    {
    }

    public function movedClassParam(Widget $param)
    {
    }

    public function movedClassReturn(): Widget
    {
    }

    public function selfToStatic(): self
    {
    }

    public function dnfType(): (SomeInterface&\Countable)|null
    {
    }

    public function newDefault(?SomeClass $param = null)
    {
    }

    /**
     * @deprecated 1.2.3 Use SomeOrg\Module1\someFunction() or SomeOrg\Module1\SomeInterface::anotherMethod() instead
     */
    public function removedWithLinks()
    {
    }
}
