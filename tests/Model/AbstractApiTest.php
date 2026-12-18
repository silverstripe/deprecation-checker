<?php

namespace SilverStripe\DeprecationChecker\Tests\Model;

use PHPUnit\Framework\TestCase;
use SilverStripe\DeprecationChecker\Tests\Support\BuildsCodeBase;

class AbstractApiTest extends TestCase
{
    use BuildsCodeBase;

    public function testDeprecationNotices(): void
    {
        $class = $this->buildCodeBase(__DIR__ . '/../fixtures/AbstractApiTest')->getClass('Fixture\Old');
        $methods = $class->getMethods();

        $this->assertSame(['1.2.0 Use something that wraps over lines'], $methods['wrapped']->getDeprecationNotices());
        $this->assertSame(['1.2 Short version', '2.0.0 Another'], $methods['twoTags']->getDeprecationNotices());
        $this->assertSame([], $methods['plain']->getDeprecationNotices());
        $this->assertSame([''], $methods['noMessage']->getDeprecationNotices());
        $this->assertCount(1, $class->getDeprecationNotices());
        $this->assertStringStartsWith('1.2.0 Use ', $class->getDeprecationNotices()[0]);
    }

    public function testMalformedDeprecationVersionIsKept(): void
    {
        $class = $this->buildCodeBase(__DIR__ . '/../fixtures/AbstractApiTest')->getClass('Fixture\Old');
        $this->assertSame(['Use something else'], $class->getMethods()['noVersion']->getDeprecationNotices());
    }

    public function testIsDeprecated(): void
    {
        $class = $this->buildCodeBase(__DIR__ . '/../fixtures/AbstractApiTest')->getClass('Fixture\Old');
        $methods = $class->getMethods();
        $this->assertTrue($class->isDeprecated());
        $this->assertTrue($methods['noMessage']->isDeprecated());
        $this->assertFalse($methods['plain']->isDeprecated());
        $this->assertFalse($methods['hidden']->isDeprecated());
    }

    public function testIsInternal(): void
    {
        $class = $this->buildCodeBase(__DIR__ . '/../fixtures/AbstractApiTest')->getClass('Fixture\Old');
        $methods = $class->getMethods();
        $this->assertTrue($class->isInternal());
        $this->assertTrue($methods['hidden']->isInternal());
        $this->assertFalse($methods['plain']->isInternal());
    }

    private function methods(string $source): array
    {
        return $this->buildFromSource($source)->getClass('Fixture\Attr')->getMethods();
    }

    public function testDeprecatedAttributeWithPositionalArguments(): void
    {
        $methods = $this->methods(<<<'PHP'
<?php

namespace Fixture;

class Attr
{
    #[\Deprecated('Use other', '1.2.0')]
    public function both(): void
    {
    }

    #[\Deprecated('Only message')]
    public function messageOnly(): void
    {
    }

    #[\deprecated]
    public function noArguments(): void
    {
    }
}
PHP);
        $this->assertTrue($methods['both']->isDeprecated());
        $this->assertSame(['1.2.0 Use other'], $methods['both']->getDeprecationNotices());
        $this->assertSame(['Only message'], $methods['messageOnly']->getDeprecationNotices());
        $this->assertTrue($methods['noArguments']->isDeprecated());
        $this->assertSame([], $methods['noArguments']->getDeprecationNotices());
    }

    public function testDeprecatedAttributeWithNamedArguments(): void
    {
        $methods = $this->methods(<<<'PHP'
<?php

namespace Fixture;

class Attr
{
    #[\Deprecated(since: '2.0', message: 'Named')]
    public function both(): void
    {
    }

    #[\Deprecated(since: '3.0')]
    public function sinceOnly(): void
    {
    }
}
PHP);
        $this->assertSame(['2.0 Named'], $methods['both']->getDeprecationNotices());
        $this->assertSame(['3.0'], $methods['sinceOnly']->getDeprecationNotices());
    }

    public function testNonStringAttributeArgumentsAreKeptAsSource(): void
    {
        $methods = $this->methods(<<<'PHP'
<?php

namespace Fixture;

class Attr
{
    #[\Deprecated(self::MESSAGE)]
    public function constant(): void
    {
    }
}
PHP);
        $this->assertSame(['self::MESSAGE'], $methods['constant']->getDeprecationNotices());
    }

    public function testUnimportedDeprecatedAttributeInNamespaceIsIgnored(): void
    {
        $methods = $this->methods(<<<'PHP'
<?php

namespace Fixture;

class Attr
{
    #[Deprecated('Not the built-in one')]
    public function local(): void
    {
    }
}
PHP);
        $this->assertFalse($methods['local']->isDeprecated());
        $this->assertSame([], $methods['local']->getDeprecationNotices());
    }

    public function testImportedDeprecatedAttributeCounts(): void
    {
        $methods = $this->methods(<<<'PHP'
<?php

namespace Fixture;

use Deprecated;

class Attr
{
    #[Deprecated('Imported')]
    public function imported(): void
    {
    }
}
PHP);
        $this->assertTrue($methods['imported']->isDeprecated());
        $this->assertSame(['Imported'], $methods['imported']->getDeprecationNotices());
    }

    public function testDocblockTagTakesPrecedenceOverAttribute(): void
    {
        $methods = $this->methods(<<<'PHP'
<?php

namespace Fixture;

class Attr
{
    /**
     * @deprecated 1.0.0 From the tag
     */
    #[\Deprecated('From the attribute', '9.9')]
    public function both(): void
    {
    }
}
PHP);
        $this->assertSame(['1.0.0 From the tag'], $methods['both']->getDeprecationNotices());
    }

    public function testDeprecatedAttributeOnClassAndProperty(): void
    {
        $class = $this->buildFromSource(<<<'PHP'
<?php

namespace Fixture;

#[\Deprecated('Class')]
class Attr
{
    #[\Deprecated('Property')]
    public int $prop = 1;
}
PHP)->getClass('Fixture\Attr');
        $this->assertSame(['Class'], $class->getDeprecationNotices());
        $this->assertSame(['Property'], $class->getProperties()['prop']->getDeprecationNotices());
    }
}
