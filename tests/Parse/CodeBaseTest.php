<?php

namespace SilverStripe\DeprecationChecker\Tests\Parse;

use PHPUnit\Framework\TestCase;
use SilverStripe\DeprecationChecker\Tests\Support\BuildsCodeBase;

class CodeBaseTest extends TestCase
{
    use BuildsCodeBase;

    public function testGetClassLikes(): void
    {
        $codeBase = $this->buildCodeBase(__DIR__ . '/../fixtures/CodeBaseTest');
        $names = array_keys($codeBase->getClassLikes());
        sort($names);
        $this->assertSame(['Fixture\Marks', 'Fixture\Shape', 'Fixture\Square', 'Fixture\Suit'], $names);
    }

    public function testGetClassIsCaseInsensitive(): void
    {
        $codeBase = $this->buildCodeBase(__DIR__ . '/../fixtures/CodeBaseTest');
        $this->assertSame('Fixture\Square', $codeBase->getClass('fixture\SQUARE')->getName());
        $this->assertSame('Fixture\Square', $codeBase->getClass('\Fixture\Square')->getName());
        $this->assertNull($codeBase->getClass('Fixture\Missing'));
    }

    public function testGetClassKinds(): void
    {
        $codeBase = $this->buildCodeBase(__DIR__ . '/../fixtures/CodeBaseTest');
        $this->assertSame('class', $codeBase->getClass('Fixture\Square')->getKind());
        $this->assertSame('interface', $codeBase->getClass('Fixture\Shape')->getKind());
        $this->assertSame('trait', $codeBase->getClass('Fixture\Marks')->getKind());
    }

    public function testEnumsAreIncluded(): void
    {
        $codeBase = $this->buildCodeBase(__DIR__ . '/../fixtures/CodeBaseTest');
        $this->assertSame('enum', $codeBase->getClass('fixture\suit')->getKind());
        $this->assertArrayHasKey('Fixture\Suit', $codeBase->getClassLikes());
    }

    public function testSameElementGivesSameObject(): void
    {
        $codeBase = $this->buildCodeBase(__DIR__ . '/../fixtures/CodeBaseTest');
        $this->assertSame($codeBase->getClass('Fixture\Square'), $codeBase->getClass('fixture\square'));
        $this->assertSame($codeBase->getClass('Fixture\Square'), $codeBase->getClassLikes()['Fixture\Square']);
    }

    public function testFilesAreRecorded(): void
    {
        $codeBase = $this->buildCodeBase(__DIR__ . '/../fixtures/CodeBaseTest');
        $expected = __DIR__ . '/../fixtures/CodeBaseTest/Things.php';
        $this->assertSame(realpath($expected), realpath($codeBase->getClass('Fixture\Square')->getFile()));
        $this->assertSame(realpath($expected), realpath($codeBase->getFunction('Fixture\make_square')->getFile()));
    }

    public function testFunctions(): void
    {
        $codeBase = $this->buildCodeBase(__DIR__ . '/../fixtures/CodeBaseTest');
        $this->assertSame(['Fixture\make_square'], array_keys($codeBase->getFunctions()));
        $function = $codeBase->getFunction('FIXTURE\Make_Square');
        $this->assertSame('Fixture\make_square', $function->getName());
        $this->assertNull($codeBase->getFunction('Fixture\missing'));
    }

    public function testClassLikesCanReachCodeBase(): void
    {
        $codeBase = $this->buildCodeBase(__DIR__ . '/../fixtures/CodeBaseTest');
        $this->assertSame($codeBase, $codeBase->getClass('Fixture\Square')->getCodeBase());
    }

    public function testConstants(): void
    {
        $codeBase = $this->buildFromSource(<<<'PHP'
<?php

namespace Fixture;

const NAMESPACED = 1;

define('GLOBAL_ONE', 2);
PHP);
        $constants = $codeBase->getConstants();
        $names = array_keys($constants);
        sort($names);
        $this->assertSame(['Fixture\NAMESPACED', 'GLOBAL_ONE'], $names);
        $this->assertSame('Fixture\NAMESPACED', $constants['Fixture\NAMESPACED']->getName());
        $this->assertSame('GLOBAL_ONE', $codeBase->getConstant('\GLOBAL_ONE')->getName());
        $this->assertSame($codeBase->getConstant('GLOBAL_ONE'), $constants['GLOBAL_ONE']);
        $this->assertNull($codeBase->getConstant('Fixture\Missing'));
    }

    public function testGetConstantIsCaseSensitive(): void
    {
        $codeBase = $this->buildFromSource("<?php\nconst FOO = 1;\n");
        $this->assertNotNull($codeBase->getConstant('FOO'));
        $this->assertNull($codeBase->getConstant('foo'));
    }

    public function testConditionalDefine(): void
    {
        $codeBase = $this->buildFromSource(<<<'PHP'
<?php

if (!defined('CONDITIONAL')) {
    define('CONDITIONAL', 1);
}
PHP);
        // The library finds defines inside if statements.
        $this->assertNotNull($codeBase->getConstant('CONDITIONAL'));
    }
}
