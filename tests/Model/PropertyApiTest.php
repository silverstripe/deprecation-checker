<?php

namespace SilverStripe\DeprecationChecker\Tests\Model;

use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Scalar\String_;
use PHPUnit\Framework\TestCase;
use SilverStripe\DeprecationChecker\Parse\CodeBase;
use SilverStripe\DeprecationChecker\Tests\Support\BuildsCodeBase;

class PropertyApiTest extends TestCase
{
    use BuildsCodeBase;

    private CodeBase $codeBase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->codeBase = $this->buildCodeBase(__DIR__ . '/../fixtures/PropertyApiTest');
    }

    public function testTypes(): void
    {
        $properties = $this->codeBase->getClass('Fixture\Properties')->getProperties();
        $this->assertSame('int|string', $properties['union']->getType());
        $this->assertSame('', $properties['untyped']->getType());
        $this->assertSame('self|null', $properties['nullable']->getType());
        $this->assertSame('int', $properties['promoted']->getType());
    }

    public function testModifiers(): void
    {
        $properties = $this->codeBase->getClass('Fixture\Properties')->getProperties();
        $this->assertTrue($properties['readonlyProp']->isReadOnly());
        $this->assertFalse($properties['union']->isReadOnly());
        $this->assertTrue($properties['config']->isStatic());
        $this->assertSame('private', $properties['config']->getVisibility());
        $this->assertSame('protected', $properties['first']->getVisibility());
    }

    public function testDefaultNodes(): void
    {
        $properties = $this->codeBase->getClass('Fixture\Properties')->getProperties();
        $this->assertInstanceOf(Array_::class, $properties['config']->getDefaultNode());
        $this->assertNull($properties['untyped']->getDefaultNode());
    }

    public function testPropertiesDeclaredTogetherKeepOwnDefaults(): void
    {
        $properties = $this->codeBase->getClass('Fixture\Properties')->getProperties();
        $this->assertSame('a', $properties['first']->getDefaultNode()->value);
        $this->assertInstanceOf(String_::class, $properties['second']->getDefaultNode());
        $this->assertSame('b', $properties['second']->getDefaultNode()->value);
    }

    public function testPromotedPropertyHasNoDefaultNode(): void
    {
        $properties = $this->codeBase->getClass('Fixture\Properties')->getProperties();
        $this->assertNull($properties['promoted']->getDefaultNode());
    }

    public function testReadOnlyDocblockTag(): void
    {
        $codeBase = $this->buildFromSource(<<<'PHP'
<?php

class Tagged
{
    /** @readonly */
    public int $tagged = 1;

    public int $plain = 1;
}
PHP);
        $properties = $codeBase->getClass('Tagged')->getProperties();
        $this->assertTrue($properties['tagged']->isReadOnly());
        $this->assertFalse($properties['plain']->isReadOnly());
    }

    public function testWriteVisibility(): void
    {
        $codeBase = $this->buildFromSource(<<<'PHP'
<?php

class Asymmetric
{
    public private(set) int $a = 1;

    public protected(set) int $b = 1;

    protected int $c = 1;
}
PHP);
        $properties = $codeBase->getClass('Asymmetric')->getProperties();
        $this->assertSame('private', $properties['a']->getWriteVisibility());
        $this->assertSame('public', $properties['a']->getVisibility());
        $this->assertSame('protected', $properties['b']->getWriteVisibility());
        $this->assertSame('', $properties['c']->getWriteVisibility());
        $this->assertSame('protected', $properties['c']->getVisibility());
    }

    public function testGetEffectiveWriteVisibility(): void
    {
        $codeBase = $this->buildFromSource(<<<'PHP'
<?php

class EffectiveWrite
{
    public readonly int $publicReadOnly;

    protected readonly int $protectedReadOnly;

    public private(set) readonly int $explicitReadOnly;

    public int $plain = 1;

    /** @readonly */
    public int $tagged = 1;

    public function __construct(public readonly int $promoted)
    {
    }
}
PHP);
        $properties = $codeBase->getClass('EffectiveWrite')->getProperties();
        $this->assertSame('protected', $properties['publicReadOnly']->getEffectiveWriteVisibility());
        $this->assertSame('protected', $properties['protectedReadOnly']->getEffectiveWriteVisibility());
        $this->assertSame('private', $properties['explicitReadOnly']->getEffectiveWriteVisibility());
        $this->assertSame('public', $properties['plain']->getEffectiveWriteVisibility());
        // The tag doesn't change how PHP treats writes
        $this->assertSame('public', $properties['tagged']->getEffectiveWriteVisibility());
        $this->assertSame('protected', $properties['promoted']->getEffectiveWriteVisibility());
    }

    public function testGetEffectiveWriteVisibilityReadOnlyClass(): void
    {
        $codeBase = $this->buildFromSource(<<<'PHP'
<?php

readonly class ReadOnlyClass
{
    public int $implicit;

    protected int $protected;

    public private(set) int $explicit;

    public function __construct(public int $promoted)
    {
    }
}

/** @readonly */
class TaggedClass
{
    public int $tagged = 1;
}
PHP);
        $properties = $codeBase->getClass('ReadOnlyClass')->getProperties();
        $this->assertSame('protected', $properties['implicit']->getEffectiveWriteVisibility());
        $this->assertSame('protected', $properties['protected']->getEffectiveWriteVisibility());
        $this->assertSame('private', $properties['explicit']->getEffectiveWriteVisibility());
        $this->assertSame('protected', $properties['promoted']->getEffectiveWriteVisibility());
        // The tag doesn't change how PHP treats writes
        $tagged = $codeBase->getClass('TaggedClass')->getProperties()['tagged'];
        $this->assertSame('public', $tagged->getEffectiveWriteVisibility());
    }

    public function testGetEffectiveWriteVisibilityInherited(): void
    {
        $codeBase = $this->buildFromSource(<<<'PHP'
<?php

readonly class ReadOnlyParent
{
    public int $fromParent;
}

readonly class ReadOnlyChild extends ReadOnlyParent
{
    use ReadOnlyTrait;
}

trait ReadOnlyTrait
{
    public readonly int $fromTrait;
}
PHP);
        $properties = $codeBase->getClass('ReadOnlyChild')->getProperties(true);
        $this->assertSame('protected', $properties['fromParent']->getEffectiveWriteVisibility());
        $this->assertSame('protected', $properties['fromTrait']->getEffectiveWriteVisibility());
    }

    public function testIsFinal(): void
    {
        $codeBase = $this->buildFromSource(<<<'PHP'
<?php

class Finals
{
    final public string $final = '';

    public string $notFinal = '';

    public function __construct(final public string $promotedFinal = '')
    {
    }
}
PHP);
        $properties = $codeBase->getClass('Finals')->getProperties();
        $this->assertTrue($properties['final']->isFinal());
        $this->assertFalse($properties['notFinal']->isFinal());
        $this->assertTrue($properties['promotedFinal']->isFinal());
    }
}
