<?php

namespace SilverStripe\DeprecationChecker\Tests\Model;

use PHPUnit\Framework\TestCase;
use SilverStripe\DeprecationChecker\Parse\CodeBase;
use SilverStripe\DeprecationChecker\Tests\Support\BuildsCodeBase;

class MethodApiTest extends TestCase
{
    use BuildsCodeBase;

    private CodeBase $codeBase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->codeBase = $this->buildCodeBase(__DIR__ . '/../fixtures/MethodApiTest');
    }

    public function testModifiers(): void
    {
        $methods = $this->codeBase->getClass('Fixture\Methods')->getMethods();
        $this->assertTrue($methods['modifiers']->isFinal());
        $this->assertTrue($methods['modifiers']->isStatic());
        $this->assertFalse($methods['modifiers']->isAbstract());
        $this->assertTrue($methods['abstractOne']->isAbstract());
        $this->assertSame('protected', $methods['abstractOne']->getVisibility());
        $this->assertSame('public', $methods['byRef']->getVisibility());
        $this->assertFalse($methods['byRef']->isReadOnly());
    }

    public function testReturnTypes(): void
    {
        $methods = $this->codeBase->getClass('Fixture\Methods')->getMethods();
        $this->assertSame('array', $methods['byRef']->getType());
        $this->assertSame('static', $methods['types']->getType());
        $this->assertSame('', $methods['noReturn']->getType());
        $this->assertSame('', $methods['abstractOne']->getType());
    }

    public function testReturnByReference(): void
    {
        $methods = $this->codeBase->getClass('Fixture\Methods')->getMethods();
        $this->assertTrue($methods['byRef']->isByRef());
        $this->assertFalse($methods['noReturn']->isByRef());
    }

    public function testParametersKeepOrderAndNames(): void
    {
        $method = $this->codeBase->getClass('Fixture\Methods')->getMethods()['byRef'];
        $this->assertSame(['list', 'name', 'rest'], array_keys($method->getParameters()));
        $this->assertSame($method->getParameters(), $method->getParameters());
    }

    public function testParameterDetails(): void
    {
        $parameters = $this->codeBase->getClass('Fixture\Methods')->getMethods()['byRef']->getParameters();
        $this->assertTrue($parameters['list']->isByRef());
        $this->assertFalse($parameters['name']->isByRef());
        $this->assertTrue($parameters['rest']->isVariadic());
        $this->assertFalse($parameters['name']->isVariadic());
        $this->assertNull($parameters['list']->getDefault());
        $this->assertSame("'a'", $parameters['name']->getDefault());
        $this->assertSame('array', $parameters['list']->getType());
    }

    public function testParameterTypes(): void
    {
        $parameters = $this->codeBase->getClass('Fixture\Methods')->getMethods()['types']->getParameters();
        $this->assertSame('Countable|null', $parameters['nullable']->getType());
        $this->assertSame('int|string', $parameters['union']->getType());
        $this->assertSame('Countable&Traversable', $parameters['both']->getType());
        $this->assertSame('mixed', $parameters['mixed']->getType());
        $this->assertSame('', $parameters['untyped']->getType());
    }

    public function testParameterOwner(): void
    {
        $class = $this->codeBase->getClass('Fixture\Methods');
        $method = $class->getMethods()['byRef'];
        $parameter = $method->getParameters()['list'];
        $this->assertSame($method, $parameter->getMethod());
        $this->assertNull($parameter->getFunction());
        $this->assertSame($class, $parameter->getClass());
        $this->assertSame($method->getFile(), $parameter->getFile());
    }

    public function testFunctionParameters(): void
    {
        $function = $this->codeBase->getFunction('Fixture\a_function');
        $this->assertSame('int|null', $function->getType());
        $parameters = $function->getParameters();
        $this->assertSame(['item', 'out'], array_keys($parameters));
        $this->assertSame('Countable', $parameters['item']->getType());
        $this->assertSame('null', $parameters['out']->getDefault());
        $this->assertTrue($parameters['out']->isByRef());
        $this->assertSame($function, $parameters['out']->getFunction());
        $this->assertNull($parameters['out']->getMethod());
        $this->assertNull($parameters['out']->getClass());
    }

    public function testPromotedConstructorParameters(): void
    {
        $parameters = $this->codeBase->getClass('Fixture\Methods')->getMethods()['__construct']->getParameters();
        $this->assertSame('int|null', $parameters['promoted']->getType());
        $this->assertSame('null', $parameters['promoted']->getDefault());
        $this->assertSame("'x'", $parameters['other']->getDefault());
    }
}
