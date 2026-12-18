<?php

namespace SilverStripe\DeprecationChecker\Tests\Model;

use PHPUnit\Framework\TestCase;
use SilverStripe\DeprecationChecker\Model\ClassLikeApi;
use SilverStripe\DeprecationChecker\Parse\CodeBase;
use SilverStripe\DeprecationChecker\Tests\Support\BuildsCodeBase;

class ClassLikeApiTest extends TestCase
{
    use BuildsCodeBase;

    private CodeBase $codeBase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->codeBase = $this->buildCodeBase(__DIR__ . '/../fixtures/ClassLikeApiTest');
    }

    private function declaringClasses(array $members): array
    {
        $declaring = [];
        foreach ($members as $name => $member) {
            $declaring[$name] = $member->getClass()->getName();
        }
        return $declaring;
    }

    private function getClass(string $name): ClassLikeApi
    {
        return $this->codeBase->getClass('Fixture\\' . $name);
    }

    public function testGetParents(): void
    {
        $this->assertSame('Fixture\ParentClass', $this->getClass('Child')->getParent()->getName());
        $this->assertSame(['Fixture\Child', 'Fixture\ParentClass'], array_map(fn ($c) => $c->getName(), $this->getClass('GrandChild')->getParents()));
        $this->assertNull($this->getClass('ParentClass')->getParent());
        $this->assertSame([], $this->getClass('ParentClass')->getParents());
    }

    public function testGetParentNameOutsideCodeBase(): void
    {
        $class = $this->getClass('ParentClass');
        $this->assertNull($class->getParentName());
        $this->assertSame('Fixture\ParentClass', $this->getClass('Child')->getParentName());
    }

    public function testDeepMethodsOwnWinsOverTraitAndParent(): void
    {
        $methods = $this->declaringClasses($this->getClass('TraitUser')->getMethods(true));
        $this->assertSame('Fixture\TraitUser', $methods['overridden']);
    }

    public function testDeepMethodsTraitWinsOverParent(): void
    {
        $methods = $this->declaringClasses($this->getClass('OwnWins')->getMethods(true));
        $this->assertSame('Fixture\Greets', $methods['overridden']);
    }

    public function testDeepMethodsTraitUsingTraitWinsOverNestedTrait(): void
    {
        $methods = $this->getClass('TraitUser')->getMethods(true);
        $this->assertSame('Fixture\UsesGreets', $methods['greet']->getClass()->getName());
    }

    public function testDeepMethodsParentTraitDoesNotBeatParentOverride(): void
    {
        $methods = $this->getClass('Child')->getMethods(true);
        $this->assertSame('Fixture\ParentClass', $methods['traitMethod']->getClass()->getName());
        $this->assertSame('string', $methods['traitMethod']->getType());
        // A trait method the parent didn't override still comes through, declared by the trait.
        $this->assertSame('Fixture\ParentTrait', $methods['parentTraitOnly']->getClass()->getName());
    }

    public function testShallowMethodsAreOwnOnly(): void
    {
        $this->assertSame(['ChildMethod'], array_keys($this->getClass('Child')->getMethods()));
        $this->assertSame(['ChildMethod'], array_keys($this->getClass('Child')->getMethods(false)));
    }

    public function testMethodKeysKeepCase(): void
    {
        $this->assertArrayHasKey('ChildMethod', $this->getClass('GrandChild')->getMethods(true));
    }

    public function testGetMethodIsCaseInsensitiveAndOwnOnly(): void
    {
        $child = $this->getClass('Child');
        $this->assertSame('ChildMethod', $child->getMethod('childmethod')->getName());
        $this->assertNull($child->getMethod('getName'));
    }

    public function testPrivateMethodsAndPropertiesAreExcluded(): void
    {
        $parent = $this->getClass('ParentClass');
        $this->assertArrayNotHasKey('privateMethod', $parent->getMethods());
        $this->assertArrayNotHasKey('hiddenProp', $parent->getProperties());
        $this->assertArrayNotHasKey('hiddenTraitMethod', $this->getClass('OwnWins')->getMethods(true));
    }

    public function testPrivateStaticPropertiesAndPrivateConstantsAreKept(): void
    {
        $parent = $this->getClass('ParentClass');
        $this->assertSame(['publicStatic', 'secret', 'prop'], array_keys($parent->getProperties()));
        $this->assertSame('private', $parent->getProperties()['secret']->getVisibility());
        $this->assertArrayHasKey('PRIVATE_CONST', $parent->getConstants());
    }

    public function testDeepProperties(): void
    {
        $properties = $this->declaringClasses($this->getClass('OwnWins')->getProperties(true));
        $this->assertSame('Fixture\Greets', $properties['traitProp']);
        $this->assertSame('Fixture\ParentClass', $properties['prop']);
        $this->assertSame('Fixture\ParentClass', $properties['secret']);
    }

    public function testDeepConstantsOverrideParent(): void
    {
        $constants = $this->declaringClasses($this->getClass('GrandChild')->getConstants(true));
        $this->assertSame('Fixture\Child', $constants['B']);
        $this->assertSame('Fixture\ParentClass', $constants['A']);
        // Constants from interfaces are not included.
        $this->assertArrayNotHasKey('IFACE_CONST', $constants);
    }

    public function testInterfaceMethodsIncludeExtendedInterfaces(): void
    {
        $methods = $this->declaringClasses($this->getClass('ExtendedHasName')->getMethods(true));
        $this->assertSame([
            'extra' => 'Fixture\ExtendedHasName',
            'getName' => 'Fixture\HasName',
            'fromInterface' => 'Fixture\HasName',
        ], $methods);
    }

    public function testGetTraitsDeepIncludesTraitsOfTraitsAndParents(): void
    {
        $this->assertSame(['Fixture\UsesGreets', 'Fixture\Greets', 'Fixture\ParentTrait'], array_keys($this->getClass('TraitUser')->getTraits(true)));
        $this->assertSame(['Fixture\ParentTrait'], array_keys($this->getClass('GrandChild')->getTraits(true)));
        $this->assertSame([], $this->getClass('GrandChild')->getTraits());
        $this->assertSame(['Fixture\UsesGreets'], array_keys($this->getClass('TraitUser')->getTraits()));
    }

    public function testGetInterfaces(): void
    {
        $this->assertSame(['Fixture\ExtendedHasName'], array_keys($this->getClass('ParentClass')->getInterfaces()));
        $this->assertSame(['Fixture\ExtendedHasName', 'Fixture\HasName'], array_keys($this->getClass('GrandChild')->getInterfaces(true)));
    }

    public function testGetParentMethodFromParent(): void
    {
        $parentMethod = $this->getClass('Child')->getParentMethod('OVERRIDDEN');
        $this->assertSame('Fixture\ParentClass', $parentMethod->getClass()->getName());
        $this->assertNull($this->getClass('Child')->getParentMethod('ChildMethod'));
    }

    public function testGetParentMethodFromInterface(): void
    {
        $parentMethod = $this->getClass('ExtendedHasName')->getParentMethod('getName');
        $this->assertSame('Fixture\HasName', $parentMethod->getClass()->getName());
        $parentMethod = $this->getClass('ParentClass')->getParentMethod('getName');
        $this->assertSame('Fixture\HasName', $parentMethod->getClass()->getName());
    }

    public function testExtensionMethodsAreAddedToOwnAndDeepMethods(): void
    {
        $target = $this->getClass('Target');
        $extension = $this->getClass('Ext');
        $added = $extension->getMethod('added');
        $copy = $target->addExtensionMethod($added, $extension);

        $this->assertSame($target, $copy->getClass());
        $this->assertSame($extension, $copy->getExtensionClass());
        $this->assertNull($added->getExtensionClass());
        $this->assertSame($extension, $added->getClass());
        $this->assertSame($copy, $target->getMethods()['added']);
        $this->assertSame($copy, $this->getClass('SubTarget')->getMethods(true)['added']);
        $this->assertSame($copy, $target->getMethod('added'));
    }

    public function testExtensionMethodDoesNotReplaceDeclaredMethod(): void
    {
        $target = $this->getClass('Target');
        $extension = $this->getClass('Ext');
        $target->addExtensionMethod($extension->getMethod('existing'), $extension);
        $this->assertNull($target->getMethod('existing')->getExtensionClass());
    }

    public function testExtensionMethodParametersBelongToCopy(): void
    {
        $target = $this->getClass('Target');
        $extension = $this->getClass('Ext');
        $copy = $target->addExtensionMethod($extension->getMethod('added'), $extension);
        $parameter = $copy->getParameters()['value'];
        $this->assertSame($copy, $parameter->getMethod());
        $this->assertSame($target, $parameter->getClass());
        $this->assertSame($extension->getMethod('added'), $extension->getMethod('added')->getParameters()['value']->getMethod());
    }

    public function testExtensionPropertiesAreAddedToOwnAndDeepProperties(): void
    {
        $target = $this->getClass('Target');
        $extension = $this->getClass('Ext');
        $copy = $target->addExtensionProperty($extension->getProperties()['db'], $extension);

        $this->assertSame($target, $copy->getClass());
        $this->assertSame($extension, $copy->getExtensionClass());
        $this->assertSame($copy, $target->getProperties()['db']);
        $this->assertSame($copy, $this->getClass('SubTarget')->getProperties(true)['db']);
        $this->assertSame($extension, $extension->getProperties()['db']->getClass());
    }

    private const ENUM_SOURCE = <<<'PHP'
<?php

namespace Fixture;

interface HasLabel
{
    public function label(): string;
}

trait Helps
{
    public function help(): void
    {
    }
}

enum Status: string implements HasLabel
{
    use Helps;

    case Draft = 'draft';
    case Live = 'live';

    public const DEFAULT = self::Draft;

    public function label(): string
    {
        return $this->name;
    }

    private function hidden(): void
    {
    }
}

enum Suit
{
    case Hearts;
}
PHP;

    public function testEnumKindAndModifiers(): void
    {
        $enum = $this->buildFromSource(self::ENUM_SOURCE)->getClass('Fixture\Status');
        $this->assertSame(ClassLikeApi::KIND_ENUM, $enum->getKind());
        $this->assertSame('enum', $enum->getKind());
        $this->assertFalse($enum->isFinal());
        $this->assertFalse($enum->isAbstract());
        $this->assertFalse($enum->isReadOnly());
        $this->assertNull($enum->getParentName());
        $this->assertNull($enum->getParent());
        $this->assertSame([], $enum->getProperties(true));
    }

    public function testEnumCasesAndBackingType(): void
    {
        $codeBase = $this->buildFromSource(self::ENUM_SOURCE);
        $this->assertSame(['Draft', 'Live'], array_keys($codeBase->getClass('Fixture\Status')->getCases()));
        $this->assertSame('string', $codeBase->getClass('Fixture\Status')->getBackingType());
        $this->assertSame('', $codeBase->getClass('Fixture\Suit')->getBackingType());
        $this->assertSame(['Hearts'], array_keys($codeBase->getClass('Fixture\Suit')->getCases()));
    }

    public function testBackingTypeInt(): void
    {
        $codeBase = $this->buildFromSource("<?php\nenum Level: int { case One = 1; }\n");
        $this->assertSame('int', $codeBase->getClass('Level')->getBackingType());
    }

    public function testNonEnumsHaveNoCasesOrBackingType(): void
    {
        $class = $this->getClass('ParentClass');
        $this->assertSame([], $class->getCases());
        $this->assertSame('', $class->getBackingType());
    }

    public function testCaseNamesAreCaseSensitive(): void
    {
        $codeBase = $this->buildFromSource("<?php\nenum Suit { case Hearts; case HEARTS; }\n");
        $this->assertSame(['Hearts', 'HEARTS'], array_keys($codeBase->getClass('Suit')->getCases()));
    }

    public function testEnumConstantsMethodsTraitsAndInterfaces(): void
    {
        $enum = $this->buildFromSource(self::ENUM_SOURCE)->getClass('Fixture\Status');
        $this->assertSame(['DEFAULT'], array_keys($enum->getConstants()));
        $this->assertSame(['label'], array_keys($enum->getMethods()));
        $this->assertSame(['label', 'help'], array_keys($enum->getMethods(true)));
        $this->assertSame(['Fixture\Helps'], array_keys($enum->getTraits()));
        $this->assertSame(['Fixture\HasLabel'], array_keys($enum->getInterfaces()));
    }

    public function testReadOnlyDocblockTagOnClass(): void
    {
        $codeBase = $this->buildFromSource(<<<'PHP'
<?php

/** @readonly */
class Tagged
{
}

class Plain
{
}
PHP);
        $this->assertTrue($codeBase->getClass('Tagged')->isReadOnly());
        $this->assertFalse($codeBase->getClass('Plain')->isReadOnly());
    }

    public function testReadOnlyKeywordOnClass(): void
    {
        $codeBase = $this->buildFromSource("<?php\nreadonly class Native {}\n");
        $this->assertTrue($codeBase->getClass('Native')->isReadOnly());
    }

    public function testIsNativeReadOnly(): void
    {
        $codeBase = $this->buildFromSource(<<<'PHP'
<?php

readonly class Native
{
}

/** @readonly */
class Tagged
{
}

class Plain
{
}

interface AnInterface
{
}

trait ATrait
{
}

enum AnEnum
{
}
PHP);
        $this->assertTrue($codeBase->getClass('Native')->isNativeReadOnly());
        // The tag doesn't make a class natively readonly
        $this->assertFalse($codeBase->getClass('Tagged')->isNativeReadOnly());
        $this->assertFalse($codeBase->getClass('Plain')->isNativeReadOnly());
        $this->assertFalse($codeBase->getClass('AnInterface')->isNativeReadOnly());
        $this->assertFalse($codeBase->getClass('ATrait')->isNativeReadOnly());
        $this->assertFalse($codeBase->getClass('AnEnum')->isNativeReadOnly());
    }

    private const NAMES_SOURCE = <<<'PHP'
<?php

namespace Fixture;

interface Base
{
}

interface Child extends Base, \Countable
{
}

class Top implements Child
{
}

class Middle extends Top implements \IteratorAggregate
{
}

class Bottom extends Middle implements BASE
{
}

class ExternalParent extends \Vendor\Missing implements \JsonSerializable
{
}

class ExtendsExternal extends ExternalParent
{
}

class Cycle extends Cycle
{
}

class CycleA extends CycleB
{
}

class CycleB extends CycleA
{
}

enum Suit implements Base
{
}
PHP;

    public function testGetParentNames(): void
    {
        $codeBase = $this->buildFromSource(self::NAMES_SOURCE);
        $this->assertSame(['Fixture\Middle', 'Fixture\Top'], $codeBase->getClass('Fixture\Bottom')->getParentNames());
        $this->assertSame([], $codeBase->getClass('Fixture\Top')->getParentNames());
        $this->assertSame([], $codeBase->getClass('Fixture\Child')->getParentNames());
        $this->assertSame([], $codeBase->getClass('Fixture\Suit')->getParentNames());
    }

    public function testGetParentNamesStopsAtParentOutsideCodeBase(): void
    {
        $codeBase = $this->buildFromSource(self::NAMES_SOURCE);
        $this->assertSame(
            ['Fixture\ExternalParent', 'Vendor\Missing'],
            $codeBase->getClass('Fixture\ExtendsExternal')->getParentNames()
        );
    }

    public function testGetParentNamesHandlesCycles(): void
    {
        $codeBase = $this->buildFromSource(self::NAMES_SOURCE);
        $this->assertSame([], $codeBase->getClass('Fixture\Cycle')->getParentNames());
        $this->assertSame(['Fixture\CycleB'], $codeBase->getClass('Fixture\CycleA')->getParentNames());
        $this->assertSame(['Fixture\CycleA'], $codeBase->getClass('Fixture\CycleB')->getParentNames());
    }

    public function testGetInterfaceNamesIsDeep(): void
    {
        $codeBase = $this->buildFromSource(self::NAMES_SOURCE);
        $names = $codeBase->getClass('Fixture\Middle')->getInterfaceNames();
        sort($names);
        $this->assertSame(['Countable', 'Fixture\Base', 'Fixture\Child', 'IteratorAggregate'], $names);
    }

    public function testGetInterfaceNamesHasNoDuplicates(): void
    {
        $codeBase = $this->buildFromSource(self::NAMES_SOURCE);
        $names = array_map('strtolower', $codeBase->getClass('Fixture\Bottom')->getInterfaceNames());
        sort($names);
        $this->assertSame(['countable', 'fixture\base', 'fixture\child', 'iteratoraggregate'], $names);
    }

    public function testGetInterfaceNamesIncludesInterfacesOutsideCodeBase(): void
    {
        $codeBase = $this->buildFromSource(self::NAMES_SOURCE);
        $this->assertSame(['JsonSerializable'], $codeBase->getClass('Fixture\ExternalParent')->getInterfaceNames());
        $this->assertSame(['JsonSerializable'], $codeBase->getClass('Fixture\ExtendsExternal')->getInterfaceNames());
    }

    public function testGetInterfaceNamesForInterfacesAndEnums(): void
    {
        $codeBase = $this->buildFromSource(self::NAMES_SOURCE);
        $names = $codeBase->getClass('Fixture\Child')->getInterfaceNames();
        sort($names);
        $this->assertSame(['Countable', 'Fixture\Base'], $names);
        $this->assertSame(['Fixture\Base'], $codeBase->getClass('Fixture\Suit')->getInterfaceNames());
    }
}
