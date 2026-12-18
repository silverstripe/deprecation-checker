<?php

namespace SomeOrg\Module1;

class AttributeDeprecations
{
    #[\Deprecated(message: 'Use newMethod() instead', since: '1.2.3')]
    public function oldMethod(): void
    {
    }
}
