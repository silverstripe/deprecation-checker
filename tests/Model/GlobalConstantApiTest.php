<?php

namespace SilverStripe\DeprecationChecker\Tests\Model;

use PHPUnit\Framework\TestCase;
use SilverStripe\DeprecationChecker\Tests\Support\BuildsCodeBase;

class GlobalConstantApiTest extends TestCase
{
    use BuildsCodeBase;

    public function testNamespacedConstant(): void
    {
        $codeBase = $this->buildFromSource("<?php\nnamespace Fixture\\Sub;\nconst FOO = 1;\n");
        $constant = $codeBase->getConstant('Fixture\\Sub\\FOO');
        $this->assertSame('Fixture\\Sub\\FOO', $constant->getName());
        $this->assertStringEndsWith('Source.php', $constant->getFile());
    }

    public function testDefineConstant(): void
    {
        $codeBase = $this->buildFromSource("<?php\ndefine('BAR', 1);\n");
        $this->assertSame('BAR', $codeBase->getConstant('BAR')->getName());
    }

    public function testDeprecatedAndInternalTags(): void
    {
        $codeBase = $this->buildFromSource(<<<'PHP'
<?php

/** @deprecated 1.0.0 Do not use */
const OLD = 1;

/** @internal */
const HIDDEN = 1;
PHP);
        $this->assertSame(['1.0.0 Do not use'], $codeBase->getConstant('OLD')->getDeprecationNotices());
        $this->assertTrue($codeBase->getConstant('HIDDEN')->isInternal());
    }
}
