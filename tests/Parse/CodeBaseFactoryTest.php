<?php

namespace SilverStripe\DeprecationChecker\Tests\Parse;

use PHPUnit\Framework\TestCase;
use SilverStripe\DeprecationChecker\Parse\CodeBaseFactory;

class CodeBaseFactoryTest extends TestCase
{
    private const MODULES = [
        ['packagist' => 'silverstripe/foo', 'type' => 'module'],
        ['packagist' => 'silverstripe/broken', 'type' => 'module'],
        ['packagist' => 'silverstripe/theme-pkg', 'type' => 'theme'],
        ['packagist' => 'silverstripe/recipe-pkg', 'type' => 'recipe'],
        ['packagist' => 'silverstripe/not-installed', 'type' => 'module'],
    ];

    /**
     * A file that can't be parsed. It's written for the test run only, so linting the repo doesn't fail on it.
     */
    private const BROKEN_FILE = __DIR__ . '/../fixtures/CodeBaseFactoryTest/cloned/from/vendor/silverstripe/broken/src/Broken.php';

    public static function setUpBeforeClass(): void
    {
        file_put_contents(self::BROKEN_FILE, "<?php\n\nnamespace Fixture\\Broken;\n\nclass Broken\n{\n    public function (\n}\n");
    }

    public static function tearDownAfterClass(): void
    {
        if (file_exists(self::BROKEN_FILE)) {
            unlink(self::BROKEN_FILE);
        }
    }

    private function createFactory(): CodeBaseFactory
    {
        return new CodeBaseFactory(self::MODULES, __DIR__ . '/../fixtures/CodeBaseFactoryTest');
    }

    public function testCreateFindsAppAndModuleClasses(): void
    {
        $codeBase = $this->createFactory()->create('from');
        $names = array_keys($codeBase->getClassLikes());
        $this->assertContains('Fixture\App\AppClass', $names);
        $this->assertContains('Fixture\Foo\FooClass', $names);
        $this->assertContains('Fixture\Broken\Fine', $names);
    }

    public function testCreateExcludesThirdpartyAndTestsDirectories(): void
    {
        $codeBase = $this->createFactory()->create('from');
        $this->assertNull($codeBase->getClass('Fixture\Foo\ThirdPartyClass'));
        $this->assertNull($codeBase->getClass('Fixture\Foo\FooInTestsDir'));
        $this->assertNull($codeBase->getClass('Fixture\Foo\DeepInTestsDir'));
        $this->assertNull($codeBase->getClass('Fixture\App\AppTestClass'));
    }

    public function testCreateExcludesHiddenFilesAndDirectories(): void
    {
        $codeBase = $this->createFactory()->create('from');
        $this->assertNull($codeBase->getClass('Fixture\Foo\InHiddenDir'));
        $this->assertNull($codeBase->getClass('Fixture\Foo\HiddenFile'));
    }

    public function testCreateSkipsThemesAndRecipes(): void
    {
        $codeBase = $this->createFactory()->create('from');
        $this->assertNull($codeBase->getClass('Fixture\Theme\ThemeClass'));
        $this->assertNull($codeBase->getClass('Fixture\Recipe\RecipeClass'));
    }

    public function testCreateUsesVersionDirectory(): void
    {
        $factory = $this->createFactory();
        $this->assertNotNull($factory->create('from')->getClass('Fixture\Foo\FooClass'));
        $this->assertNull($factory->create('to')->getClass('Fixture\Foo\FooClass'));
        $this->assertNotNull($factory->create('to')->getClass('Fixture\App\AppClass'));
    }

    public function testParseFailureBecomesProblem(): void
    {
        $factory = $this->createFactory();
        $factory->create('from');
        $problems = array_filter($factory->getProblems(), fn ($problem) => $problem->getFile() !== null);
        $this->assertCount(1, $problems);
        $problem = array_values($problems)[0];
        $this->assertStringEndsWith('Broken.php', $problem->getFile());
        $this->assertNotSame('', $problem->getMessage());
        $this->assertSame(7, $problem->getLine());
    }

    public function testMissingPackageBecomesProblem(): void
    {
        $factory = $this->createFactory();
        $factory->create('from');
        $messages = [];
        foreach ($factory->getProblems() as $problem) {
            if ($problem->getFile() === null) {
                $messages[] = $problem->getMessage();
                $this->assertNull($problem->getLine());
            }
        }
        $this->assertSame(["No path for silverstripe/not-installed in 'from'"], $messages);
    }

    public function testProblemsAccumulateAcrossCreateCalls(): void
    {
        $factory = $this->createFactory();
        $factory->create('from');
        $afterFrom = count($factory->getProblems());
        $factory->create('to');
        // The "to" version has no modules at all, so every module is a problem.
        $this->assertSame($afterFrom + 3, count($factory->getProblems()));
    }
}
