<?php

namespace SilverStripe\DeprecationChecker\Tests\Model;

use LogicException;
use phpDocumentor\Reflection\Php\Argument;
use PHPUnit\Framework\TestCase;
use SilverStripe\DeprecationChecker\Model\ParameterApi;
use SilverStripe\DeprecationChecker\Parse\SourceNodes;
use SilverStripe\DeprecationChecker\Tests\Support\BuildsCodeBase;

class ParameterApiTest extends TestCase
{
    use BuildsCodeBase;

    public function testForOwnerThrowsWithoutParamNodes(): void
    {
        $codeBase = $this->buildCodeBase(__DIR__ . '/../fixtures/MethodApiTest');
        $method = $codeBase->getClass('Fixture\Methods')->getMethods()['byRef'];
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('No source nodes for parameter $missing of byRef()');
        ParameterApi::forOwner($method, [new Argument('missing')], new SourceNodes());
    }
}
