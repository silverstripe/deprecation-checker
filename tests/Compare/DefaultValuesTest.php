<?php

namespace SilverStripe\DeprecationChecker\Tests\Compare;

use LogicException;
use PhpParser\Node\Expr;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SilverStripe\DeprecationChecker\Compare\DefaultValues;

class DefaultValuesTest extends TestCase
{
    private function parseExpr(string $expr, bool $namespaced = true): Expr
    {
        $namespace = $namespaced ? 'namespace Foo;' : '';
        $code = "<?php $namespace use Bar\\Baz; class Test { public \$value = $expr; }";
        $nodes = (new ParserFactory())->createForNewestSupportedVersion()->parse($code);
        $nodes = (new NodeTraverser(new NameResolver()))->traverse($nodes);
        $class = $namespaced ? $nodes[0]->stmts[1] : $nodes[1];
        return $class->stmts[0]->props[0]->default;
    }

    public function testForParam(): void
    {
        $this->assertNull(DefaultValues::forParam(null));
        $this->assertSame('Bar\Baz::class', DefaultValues::forParam($this->parseExpr('Baz::class')));
        $this->assertSame('null', DefaultValues::forParam($this->parseExpr('null')));
        $this->assertSame('[1, 2]', DefaultValues::forParam($this->parseExpr('[1, 2]')));
    }

    public static function provideForParamConstantsIgnoreNamespace(): array
    {
        return [
            'null' => ['null', 'null'],
            'false' => ['false', 'false'],
            'global constant' => ['PHP_EOL', 'PHP_EOL'],
        ];
    }

    #[DataProvider('provideForParamConstantsIgnoreNamespace')]
    public function testForParamConstantsIgnoreNamespace(string $expr, string $expected): void
    {
        $this->assertSame($expected, DefaultValues::forParam($this->parseExpr($expr, true)));
        $this->assertSame($expected, DefaultValues::forParam($this->parseExpr($expr, false)));
    }

    public static function provideForProperty(): array
    {
        return [
            'null' => ['null', 'null'],
            'string' => ["'abc'", "'abc'"],
            'int' => ['12', '12'],
            'float' => ['1.5', '1.5'],
            'negative int' => ['-3', '-3'],
            'bool' => ['true', 'true'],
            'class constant' => ['Baz::FOO', 'Bar\Baz::FOO'],
            'class name' => ['Baz::class', 'Bar\Baz'],
            'self class name' => ['self::class', 'self'],
            'magic class' => ['__CLASS__', 'My\Class'],
            'concatenation' => ["'a' . 'b'", "'ab'"],
            'array' => ["['a' => 1, 'b' => Baz::class]", ['a' => '1', 'b' => 'Bar\Baz']],
            'nested array' => ["['a' => ['b' => 'c']]", ['a' => ['b' => "'c'"]]],
            'empty array' => ['[]', []],
        ];
    }

    #[DataProvider('provideForProperty')]
    public function testForProperty(string $expr, string|array $expected): void
    {
        $this->assertSame($expected, DefaultValues::forProperty($this->parseExpr($expr), 'My\Class'));
    }

    public function testForPropertyWithNoDefault(): void
    {
        $this->assertSame('null', DefaultValues::forProperty(null, 'My\Class'));
    }

    public function testForPropertyWithUnsupportedNode(): void
    {
        $this->expectException(LogicException::class);
        DefaultValues::forProperty($this->parseExpr('new \stdClass()'), 'My\Class');
    }

    public function testExtensionClasses(): void
    {
        $node = $this->parseExpr("[Baz::class, 'NotAClass', self::class]");
        $this->assertSame(['Bar\Baz', null, 'self'], DefaultValues::extensionClasses($node));
        $this->assertSame([], DefaultValues::extensionClasses(null));
        $this->assertSame([], DefaultValues::extensionClasses($this->parseExpr("'string'")));
    }
}
