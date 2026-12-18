<?php

namespace SilverStripe\DeprecationChecker\Tests\Parse;

use LogicException;
use phpDocumentor\Reflection\Fqsen;
use phpDocumentor\Reflection\Php\Method;
use PHPUnit\Framework\TestCase;
use SilverStripe\DeprecationChecker\Parse\SourceNodes;

class SourceNodesTest extends TestCase
{
    public function testForThrowsWithoutMetadata(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('No source nodes for ' . Method::class);
        SourceNodes::for(new Method(new Fqsen('\Foo::bar()')));
    }
}
