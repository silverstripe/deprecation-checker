<?php

namespace SomeOrg\Module1;

use SomeOrg\Module1\New\Widget;

class TypeChanges
{
    public function implicitNullable(?SomeInterface $param = null)
    {
    }

    public function movedClassParam(Widget $param)
    {
    }

    public function movedClassReturn(): Widget
    {
    }

    public function selfToStatic(): static
    {
    }

    public function dnfType(): (SomeClass&SomeInterface)|null
    {
    }

    public function newDefault(?SomeClass $param = new SomeClass())
    {
    }
}
