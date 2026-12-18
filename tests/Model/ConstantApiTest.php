<?php

namespace SilverStripe\DeprecationChecker\Tests\Model;

use PHPUnit\Framework\TestCase;
use SilverStripe\DeprecationChecker\Tests\Support\BuildsCodeBase;

class ConstantApiTest extends TestCase
{
    use BuildsCodeBase;

    public function testTypeVisibilityAndFinal(): void
    {
        $class = $this->buildCodeBase(__DIR__ . '/../fixtures/ConstantApiTest')->getClass('Fixture\Constants');
        $constants = $class->getConstants();
        $this->assertSame('string', $constants['TYPED']->getType());
        $this->assertSame('', $constants['UNTYPED']->getType());
        $this->assertSame('int|null', $constants['NULLABLE']->getType());
        $this->assertSame('protected', $constants['UNTYPED']->getVisibility());
        $this->assertSame('public', $constants['TYPED']->getVisibility());
        $this->assertTrue($constants['NULLABLE']->isFinal());
        $this->assertFalse($constants['TYPED']->isFinal());
        $this->assertSame($class, $constants['TYPED']->getClass());
    }
}
