<?php

namespace SilverStripe\DeprecationChecker\Tests\Model;

use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SilverStripe\DeprecationChecker\Model\TypeFormatter;

class TypeFormatterTest extends TestCase
{
    public static function provideFormat(): array
    {
        return [
            'none' => ['', ''],
            'builtin' => ['int', ': int'],
            'mixed is not none' => ['mixed', ': mixed'],
            'nullable builtin' => ['string|null', ': ?string'],
            'nullable class' => ['Foo\Bar|null', ': ?Bar'],
            'class is fully qualified' => ['Foo\Bar', ': Bar'],
            'already qualified' => ['Other\Thing', ': \Other\Thing'],
            'union' => ['int|string|Foo\Bar', ': int|string|Bar'],
            'union with null' => ['int|null', ': int|null'],
            'intersection' => ['Foo\Bar&Countable', ': Bar&\Countable'],
            'dnf' => ['(Foo\Bar&Countable)|null', ': (Bar&\Countable)|null'],
            'dnf with two groups' => ['(Foo\Bar&Countable)|(Foo\Baz&Iterator)', ': (Bar&\Countable)|(Baz&\Iterator)'],
            'self' => ['self', ': self'],
            'static' => ['static', ': static'],
            'nullable self' => ['self|null', ': ?self'],
            'parent' => ['parent', ': parent'],
            'void' => ['void', ': void'],
        ];
    }

    #[DataProvider('provideFormat')]
    public function testFormat(string $expected, string $returnType): void
    {
        $code = "<?php namespace Foo; use Foo\\Bar; use Foo\\Baz; function test()$returnType {}";
        $nodes = (new ParserFactory())->createForNewestSupportedVersion()->parse($code);
        $traverser = new NodeTraverser(new NameResolver());
        $nodes = $traverser->traverse($nodes);
        $function = $nodes[0]->stmts[2];
        $this->assertInstanceOf(Function_::class, $function);
        $this->assertSame($expected, TypeFormatter::format($function->getReturnType()));
    }
}
