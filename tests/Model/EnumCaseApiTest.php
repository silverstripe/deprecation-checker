<?php

namespace SilverStripe\DeprecationChecker\Tests\Model;

use PHPUnit\Framework\TestCase;
use SilverStripe\DeprecationChecker\Tests\Support\BuildsCodeBase;

class EnumCaseApiTest extends TestCase
{
    use BuildsCodeBase;

    public function testBackedCaseValues(): void
    {
        $codeBase = $this->buildFromSource(<<<'PHP'
<?php

namespace Fixture;

enum Status: string
{
    case Draft = 'draft';
    case Live = 'live';
}

enum Level: int
{
    case One = 1;
}
PHP);
        $cases = $codeBase->getClass('Fixture\Status')->getCases();
        $this->assertSame('Draft', $cases['Draft']->getName());
        $this->assertSame("'draft'", $cases['Draft']->getValue());
        $this->assertSame("'live'", $cases['Live']->getValue());
        $this->assertSame('1', $codeBase->getClass('Fixture\Level')->getCases()['One']->getValue());
    }

    public function testPureCaseHasNoValue(): void
    {
        $codeBase = $this->buildFromSource("<?php\nenum Suit { case Hearts; }\n");
        $case = $codeBase->getClass('Suit')->getCases()['Hearts'];
        $this->assertNull($case->getValue());
        $this->assertSame($codeBase->getClass('Suit'), $case->getClass());
        $this->assertStringEndsWith('Source.php', $case->getFile());
    }

    public function testDeprecatedCase(): void
    {
        $codeBase = $this->buildFromSource(<<<'PHP'
<?php

enum Suit
{
    /** @deprecated 1.0.0 Use Spades */
    case Hearts;

    #[\Deprecated('Use Hearts', '2.0')]
    case Clubs;

    case Spades;
}
PHP);
        $cases = $codeBase->getClass('Suit')->getCases();
        $this->assertSame(['1.0.0 Use Spades'], $cases['Hearts']->getDeprecationNotices());
        $this->assertSame(['2.0 Use Hearts'], $cases['Clubs']->getDeprecationNotices());
        $this->assertFalse($cases['Spades']->isDeprecated());
    }

    public function testEvaluatedValueIgnoresHowValueIsWritten(): void
    {
        $codeBase = $this->buildFromSource(<<<'PHP'
<?php

enum Single: string
{
    case Quoted = 'a';
}

enum Double: string
{
    case Quoted = "a";
}

enum Hex: int
{
    case Number = 0x1;
}

enum Decimal: int
{
    case Number = 1;
}
PHP);
        $cases = fn (string $enum, string $case) => $codeBase->getClass($enum)->getCases()[$case];
        $this->assertNotSame($cases('Single', 'Quoted')->getValue(), $cases('Double', 'Quoted')->getValue());
        $this->assertSame($cases('Single', 'Quoted')->getEvaluatedValue(), $cases('Double', 'Quoted')->getEvaluatedValue());
        $this->assertSame($cases('Decimal', 'Number')->getEvaluatedValue(), $cases('Hex', 'Number')->getEvaluatedValue());
    }

    public function testEvaluatedValueFallsBackToSource(): void
    {
        $codeBase = $this->buildFromSource("<?php\nenum Suit: string { case Hearts = self::OTHER; case Pure; }\n");
        $cases = $codeBase->getClass('Suit')->getCases();
        $this->assertSame($cases['Hearts']->getValue(), $cases['Hearts']->getEvaluatedValue());
        $this->assertNull($cases['Pure']->getEvaluatedValue());
    }
}
