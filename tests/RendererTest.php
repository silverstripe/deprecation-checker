<?php

namespace SilverStripe\DeprecationChecker\Tests;

use PHPUnit\Framework\TestCase;
use SilverStripe\DeprecationChecker\Compare\BreakingChangesComparer;
use SilverStripe\DeprecationChecker\Parse\CodeBase;
use SilverStripe\DeprecationChecker\Parse\CodeBaseFactory;
use SilverStripe\DeprecationChecker\Render\Renderer;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

class RendererTest extends TestCase
{
    private static CodeBase $codeBase;

    public static function setUpBeforeClass(): void
    {
        // Note that from-only wouldn't be included in the supported modules list
        // because we only care about modules in the "to" list. See GenerateCommand::findSupportedModules().
        // But we do have some code in some-org/from-only to check that this list is respected.
        $supportedModules = [
            'some-org/module1' => [
                'type' => 'module',
                'packagist' => 'some-org/module1',
            ],
            'some-org/module2' => [
                'type' => 'module',
                'packagist' => 'some-org/module2',
            ],
            'some-org/to-only' => [
                'type' => 'module',
                'packagist' => 'some-org/to-only',
            ],
            'some-org/some-recipe' => [
                'type' => 'recipe',
                'packagist' => 'some-org/some-recipe',
            ],
            'some-org/some-theme' => [
                'type' => 'theme',
                'packagist' => 'some-org/some-theme',
            ],
            // We need to include framework with some stubs for some of the type checks
            // e.g. checking for the configurable trait on DataObject subclasses.
            'silverstripe/framework' => [
                'type' => 'module',
                'packagist' => 'silverstripe/framework',
            ],
        ];
        // The renderer needs the "to" code base so it knows if classes exist in that version or not.
        // This is important for creating API links only for API that actually exists in that version of our code.
        $factory = new CodeBaseFactory($supportedModules, Path::join(__DIR__, 'fixture-code'));
        RendererTest::$codeBase = $factory->create(BreakingChangesComparer::TO);
    }

    public static function tearDownAfterClass(): void
    {
        // Remove the twig cache from running the test.
        $cacheDir = Path::join(__DIR__, 'fixture-code/cache');
        if (is_dir($cacheDir)) {
            $filesystem = new Filesystem();
            $filesystem->remove($cacheDir);
        }
    }

    public function testRender()
    {
        $fixtureDir = Path::join(__DIR__, 'fixture-code');
        $outputFile = Path::join($fixtureDir, 'render-output/changelog.md');
        $renderer = new Renderer(['branch' => 'old version'], ['branch' => 'new version'], RendererTest::$codeBase);
        $renderer->render(BreakingChangesComparerTest::getExpectedChanges(), $fixtureDir, $outputFile);
        $this->assertStringEqualsFile($outputFile, $this->getExpected());
    }

    private function getExpected(): string
    {
        return <<<'MD'
        ## Full list of removed and changed API (by module, alphabetically) {#api-removed-and-changed}

        This section contains the full list of APIs that have been changed or removed between Silverstripe CMS old version and new version. You most likely don't need to read the entire list. But it can be a useful reference to have open when upgrading a project or module.

        <details>
        <summary>Reveal full list of API changes</summary>

        <!-- markdownlint-disable proper-names enhanced-proper-names -->

        ### `app/ dir (from one of the recipes)`

        - Removed deprecated constant `APP_REMOVED_CONST` - use something else instead

        ### `some-org/module1`

        - Removed deprecated class `SomeOrg\Module1\HierarchyRemovedBase` - no longer needed
        - Removed deprecated class `SomeOrg\Module1\RemovedImplementer` - removed with its interface
        - Removed deprecated class `SomeOrg\Module1\SomeClassTwo` - 1.2 Version number format is wrong!!
        - Removed deprecated enum `SomeOrg\Module1\RemovedDeprecatedEnum` - use Status instead
        - Removed deprecated enum `SomeOrg\Module1\RemovedEnum`
        - Removed deprecated interface `SomeOrg\Module1\SomeInterfaceTwo` - this interface has been deprecated, hurray!
        - Removed deprecated trait `SomeOrg\Module1\SomeTraitTwo`
        - Removed deprecated method `SomeOrg\Module1\AttributeDeprecations::oldMethod()` - use newMethod() instead
        - Removed deprecated method `SomeOrg\Module1\Model\ModelTwo::moveMethodToExtensionButNot()`
        - Removed deprecated method `SomeOrg\Module1\SomeTrait::thirdMethod()`
        - Removed deprecated method `SomeOrg\Module1\TypeChanges::removedWithLinks()` - use `SomeOrg\Module1\someFunction()` or [`SomeInterface::anotherMethod()`](api:SomeOrg\Module1\SomeInterface::anotherMethod()) instead
        - Removed deprecated database field `FieldOne` in [`ModelOne`](api:SomeOrg\Module1\Model\ModelOne)
        - Removed deprecated `has_one` relation `FirstRelation` in [`ModelOne`](api:SomeOrg\Module1\Model\ModelOne)
        - Removed deprecated `has_one` relation `FromExtensionHasOne` in [`ExtensionClassTwo`](api:SomeOrg\Module1\Extension\ExtensionClassTwo)
        - Removed deprecated `has_one` relation `FromExtensionHasOne` in [`ExtensionClass`](api:SomeOrg\Module1\Extension\ExtensionClass)
        - Removed deprecated `has_one` relation `FromExtensionHasOne` in [`ModelTwo`](api:SomeOrg\Module1\Model\ModelTwo)
        - Removed deprecated `has_many` relation `HasManyOne` in [`ModelOne`](api:SomeOrg\Module1\Model\ModelOne)
        - Removed deprecated `many_many` relation `ManyManyFour` in [`ModelOne`](api:SomeOrg\Module1\Model\ModelOne)
        - Removed deprecated `belongs_to` relation `BelongsToTwo` in [`ModelOne`](api:SomeOrg\Module1\Model\ModelOne)
        - Removed deprecated `belongs_many_many` relation `BelongsManyOne` in [`ModelOne`](api:SomeOrg\Module1\Model\ModelOne)
        - Removed deprecated config `SomeOrg\Module1\Extension\ExtensionClass.has_one`
        - Removed deprecated config `SomeOrg\Module1\Extension\ExtensionClassTwo.has_one` - replaced with [`ExtensionClass.has_one`](api:SomeOrg\Module1\Extension\ExtensionClass->has_one)
        - Removed deprecated config `SomeOrg\Module1\Model\ModelOne.someConfig`
        - Removed deprecated property `SomeOrg\Module1\Model\ModelOne->wasProtected`
        - Removed deprecated property `SomeOrg\Module1\SomeInterface->someProperty`
        - Removed deprecated property `SomeOrg\Module1\SomeTrait->someProperty`
        - Removed deprecated constant `REMOVED_DEFINE` - use KEPT_CONST instead
        - Removed deprecated constant `REMOVED_UNDEPRECATED_DEFINE`
        - Removed deprecated constant `SomeOrg\Module1\MALFORMED_CONST` - malformed version
        - Removed deprecated constant `SomeOrg\Module1\REMOVED_CONST` - use `SomeOrg\Module1\KEPT_CONST` instead
        - Removed deprecated constant `SomeOrg\Module1\REMOVED_UNDEPRECATED_CONST`
        - Removed deprecated enum case `SomeOrg\Module1\CaseChanges::AttributeCase` - use Kept instead
        - Removed deprecated enum case `SomeOrg\Module1\CaseChanges::MalformedCase` - malformed version
        - Removed deprecated enum case `SomeOrg\Module1\Status::Gone`
        - Removed deprecated enum case `SomeOrg\Module1\Status::Removed` - use Status::Draft instead
        - Removed deprecated function `someGlobalFunction()`
        - Removed deprecated parameter `$param2` in [`SomeInterface::anotherMethod()`](api:SomeOrg\Module1\SomeInterface::anotherMethod())
        - Removed deprecated parameter `$returnMe` in [`ModelOne::someMethod()`](api:SomeOrg\Module1\Model\ModelOne::someMethod())
        - Class [`SomeClass`](api:SomeOrg\Module1\SomeClass) is now internal and should not be used
        - Property [`SomeTrait->wasProtected`](api:SomeOrg\Module1\SomeTrait->wasProtected) is now internal and should not be used
        - Constant `SomeOrg\Module1\BECOMES_INTERNAL_CONST` is now internal and should not be used
        - Enum case [`CaseChanges::BecomesInternal`](api:SomeOrg\Module1\CaseChanges::BecomesInternal) is now internal and should not be used
        - Changed visibility for method [`SomeTrait::anotherMethod()`](api:SomeOrg\Module1\SomeTrait::anotherMethod()) from `public` to `protected`
        - Changed visibility for property [`PropertyChanges.configLosesStatic`](api:SomeOrg\Module1\PropertyChanges->configLosesStatic) from `private` to `protected`
        - Changed visibility for property [`PropertyModifiers->becomesPrivate`](api:SomeOrg\Module1\PropertyModifiers->becomesPrivate) from `protected` to `private`
        - Changed write visibility for property [`PropertyChanges->gainsPrivateSet`](api:SomeOrg\Module1\PropertyChanges->gainsPrivateSet) from `public` to `private`
        - Changed write visibility for property [`PropertyModifiers->becomesSymmetric`](api:SomeOrg\Module1\PropertyModifiers->becomesSymmetric) from `private` to `public`
        - Changed write visibility for property [`PropertyModifiers->readOnlyGainsPrivateSet`](api:SomeOrg\Module1\PropertyModifiers->readOnlyGainsPrivateSet) from `protected` to `private`
        - Changed write visibility for property [`ReadOnlyClassProperties->gainsPrivateSet`](api:SomeOrg\Module1\ReadOnlyClassProperties->gainsPrivateSet) from `protected` to `private`
        - Changed return type for method [`ModelOne::anotherMethod()`](api:SomeOrg\Module1\Model\ModelOne::anotherMethod()) from dynamic to `bool|`[`DataObject`](api:SilverStripe\ORM\DataObject)
        - Changed return type for method [`ModelOne::someMethod()`](api:SomeOrg\Module1\Model\ModelOne::someMethod()) from `array` to `string|int`
        - Changed return type for method [`ModelOne::thirdMethod()`](api:SomeOrg\Module1\Model\ModelOne::thirdMethod()) from dynamic to `array`
        - Changed return type for method [`ModelTwo::moveMethodToExtension()`](api:SomeOrg\Module1\Model\ModelTwo::moveMethodToExtension()) from dynamic to `void`
        - Changed return type for method [`SomeInterface::thirdMethod()`](api:SomeOrg\Module1\SomeInterface::thirdMethod()) from dynamic to `void`
        - Changed return type for method [`SomeTrait::someMethod()`](api:SomeOrg\Module1\SomeTrait::someMethod()) from `array` to `array|null`
        - Changed return type for method [`TypeChanges::dnfType()`](api:SomeOrg\Module1\TypeChanges::dnfType()) from `(`[`SomeInterface`](api:SomeOrg\Module1\SomeInterface)`&Countable)|null` to `(`[`SomeClass`](api:SomeOrg\Module1\SomeClass)`&`[`SomeInterface`](api:SomeOrg\Module1\SomeInterface)`)|null`
        - Changed return type for method [`TypeChanges::movedClassReturn()`](api:SomeOrg\Module1\TypeChanges::movedClassReturn()) from `SomeOrg\Module1\Old\Widget` to `SomeOrg\Module1\New\Widget`
        - Changed return type for method [`TypeChanges::selfToStatic()`](api:SomeOrg\Module1\TypeChanges::selfToStatic()) from `self` to `static`
        - Changed return type for function [`someGlobalFunctionThree()`](api:someGlobalFunctionThree()) from `bool|null` to `null`
        - Changed type of enum [`BecomesEnum`](api:SomeOrg\Module1\BecomesEnum) from `class` to `enum`
        - Changed type of interface [`ChangesKind`](api:SomeOrg\Module1\ChangesKind) from `class` to `interface`
        - Changed type of database field `FieldTwo` in [`ModelOne`](api:SomeOrg\Module1\Model\ModelOne) from `'Enum("Red,Blue,Green","Blue")'` to `'Enum("Red,Blue,Green","Red")'`
        - Changed type of database field `FromExtensionDB` in [`ExtensionClass`](api:SomeOrg\Module1\Extension\ExtensionClass) from `'Boolean(true)'` to `'Boolean(false)'`
        - Changed type of database field `FromExtensionDB` in [`ModelTwo`](api:SomeOrg\Module1\Model\ModelTwo) from `'Boolean(true)'` to `'Boolean(false)'`
        - Changed type of database field `MoveToExtension` in [`ModelTwo`](api:SomeOrg\Module1\Model\ModelTwo) from `'HTMLText'` to `'Varchar'`
        - Changed type of fixed database field `SomeField` in [`ModelOne`](api:SomeOrg\Module1\Model\ModelOne) from `'SomeSpec'` to `'SomeChangedSpec'`
        - Changed type of `has_one` relation `ThirdRelation` in [`ModelOne`](api:SomeOrg\Module1\Model\ModelOne) from [`DataObject`](api:SilverStripe\ORM\DataObject) to [`Member`](api:SilverStripe\Security\Member)
        - Changed type of `has_many` relation `FromExtensionHasMany` in [`ExtensionClassTwo`](api:SomeOrg\Module1\Extension\ExtensionClassTwo) from [`ModelOne`](api:SomeOrg\Module1\Model\ModelOne) to [`ModelTwo`](api:SomeOrg\Module1\Model\ModelTwo)
        - Changed type of `has_many` relation `FromExtensionHasMany` in [`ModelTwo`](api:SomeOrg\Module1\Model\ModelTwo) from [`ModelOne`](api:SomeOrg\Module1\Model\ModelOne) to [`ModelTwo`](api:SomeOrg\Module1\Model\ModelTwo)
        - Changed type of `has_many` relation `HasManyThree` in [`ModelOne`](api:SomeOrg\Module1\Model\ModelOne) from `'`[`ModelOne`](api:SomeOrg\Module1\Model\ModelOne)`.FirstRelation'` to [`DataObject`](api:SilverStripe\ORM\DataObject)
        - Changed type of `has_many` relation `HasManyTwo` in [`ModelOne`](api:SomeOrg\Module1\Model\ModelOne) from `'`[`ModelTwo`](api:SomeOrg\Module1\Model\ModelTwo)`.SomeRelation'` to `'`[`ModelTwo`](api:SomeOrg\Module1\Model\ModelTwo)`.SomeOtherRelation'`
        - Changed type of `belongs_to` relation `BelongsToOne` in [`ModelOne`](api:SomeOrg\Module1\Model\ModelOne) from `'`[`Member`](api:SilverStripe\Security\Member)`.SomeRelation'` to [`Member`](api:SilverStripe\Security\Member)
        - Changed type of `belongs_many_many` relation `BelongsManyTwo` in [`ModelOne`](api:SomeOrg\Module1\Model\ModelOne) from [`ModelTwo`](api:SomeOrg\Module1\Model\ModelTwo) to `'`[`ModelOne`](api:SomeOrg\Module1\Model\ModelOne)`.SomeRelation'`
        - Changed type of property [`ModelOne->someProperty`](api:SomeOrg\Module1\Model\ModelOne->someProperty) from `bool` to `string`
        - Changed type of parameter `$changeType` in [`ModelOne::fourthMethod()`](api:SomeOrg\Module1\Model\ModelOne::fourthMethod()) from `string` to `int|null`
        - Changed type of parameter `$param2` in [`ModelOne::anotherMethod()`](api:SomeOrg\Module1\Model\ModelOne::anotherMethod()) from `array` to dynamic
        - Changed type of parameter `$param` in [`TypeChanges::movedClassParam()`](api:SomeOrg\Module1\TypeChanges::movedClassParam()) from `SomeOrg\Module1\Old\Widget` to `SomeOrg\Module1\New\Widget`
        - Changed type of parameter `$someArg2` in [`someGlobalFunctionTwo()`](api:someGlobalFunctionTwo()) from `bool` to dynamic
        - Changed type of parameter `$someParam` in [`ModelOne::anotherMethod()`](api:SomeOrg\Module1\Model\ModelOne::anotherMethod()) from dynamic to `array|null`
        - Changed type of parameter `$string` in [`someGlobalFunctionFour()`](api:someGlobalFunctionFour()) from `string` to `int|null`
        - Changed backing type for enum [`Level`](api:SomeOrg\Module1\Level) from `int` to `string`
        - Class [`DropsParent`](api:SomeOrg\Module1\DropsParent) no longer extends [`HierarchyBase`](api:SomeOrg\Module1\HierarchyBase)
        - Class [`KeepsInterfaceDirectly`](api:SomeOrg\Module1\KeepsInterfaceDirectly) no longer extends [`KeepsInterfaceParent`](api:SomeOrg\Module1\KeepsInterfaceParent)
        - Class [`SwitchedParent`](api:SomeOrg\Module1\SwitchedParent) no longer extends [`KeepsInterfaceParent`](api:SomeOrg\Module1\KeepsInterfaceParent). This includes interfaces inherited through that class
        - Class [`DropsChildInterface`](api:SomeOrg\Module1\DropsChildInterface) no longer implements [`KeptChildInterface`](api:SomeOrg\Module1\KeptChildInterface). This includes interfaces inherited through that interface
        - Class [`DropsInterfaces`](api:SomeOrg\Module1\DropsInterfaces) no longer implements `Countable`
        - Class [`LosesInterface`](api:SomeOrg\Module1\LosesInterface) no longer implements [`LostInterface`](api:SomeOrg\Module1\LostInterface)
        - Class [`UnderInternal`](api:SomeOrg\Module1\UnderInternal) no longer implements [`DeepInterface`](api:SomeOrg\Module1\DeepInterface)
        - Enum [`EnumLosesInterface`](api:SomeOrg\Module1\EnumLosesInterface) no longer implements [`EnumInterface`](api:SomeOrg\Module1\EnumInterface)
        - Interface [`HierarchyChildInterface`](api:SomeOrg\Module1\HierarchyChildInterface) no longer extends [`HierarchyInterface`](api:SomeOrg\Module1\HierarchyInterface)
        - Renamed parameter `$returnMe` in [`SomeTrait::someMethod()`](api:SomeOrg\Module1\SomeTrait::someMethod()) to `$return`
        - Renamed parameter `$someParam` in [`ModelOne::anotherMethod()`](api:SomeOrg\Module1\Model\ModelOne::anotherMethod()) to `$param`
        - Renamed parameter `$someParam` in [`SomeInterface::anotherMethod()`](api:SomeOrg\Module1\SomeInterface::anotherMethod()) to `$someOtherParam`
        - Renamed parameter `$string` in [`someGlobalFunctionThree()`](api:someGlobalFunctionThree()) to `$stringRenamed`
        - Added new parameter `$anotherParam` in [`SomeInterface::someMethod()`](api:SomeOrg\Module1\SomeInterface::someMethod())
        - Added new parameter `$newArg` in [`someGlobalFunctionThree()`](api:someGlobalFunctionThree())
        - Added new parameter `$param2` in [`SomeTrait::someMethod()`](api:SomeOrg\Module1\SomeTrait::someMethod())
        - Method [`ModelOne::someMethod()`](api:SomeOrg\Module1\Model\ModelOne::someMethod()) is now static
        - Method [`SomeInterface::thirdMethod()`](api:SomeOrg\Module1\SomeInterface::thirdMethod()) is no longer static
        - Method [`SomeTrait::anotherMethod()`](api:SomeOrg\Module1\SomeTrait::anotherMethod()) is now static
        - Property [`PropertyChanges->becomesNonStatic`](api:SomeOrg\Module1\PropertyChanges->becomesNonStatic) is no longer static
        - Property [`PropertyChanges->becomesStatic`](api:SomeOrg\Module1\PropertyChanges->becomesStatic) is now static
        - Class [`ModelOne`](api:SomeOrg\Module1\Model\ModelOne) is now abstract
        - Method [`ModelOne::someMethod()`](api:SomeOrg\Module1\Model\ModelOne::someMethod()) is now abstract
        - Method [`SomeTrait::anotherMethod()`](api:SomeOrg\Module1\SomeTrait::anotherMethod()) is now abstract
        - Property [`PropertyModifiers->becomesFinal`](api:SomeOrg\Module1\PropertyModifiers->becomesFinal) is now final and cannot be overridden
        - Function [`someGlobalFunctionFive()`](api:someGlobalFunctionFive()) no longer returns its value by reference
        - Function [`someGlobalFunctionSix()`](api:someGlobalFunctionSix()) now returns its value by reference
        - Parameter `$param2` in [`ModelOne::anotherMethod()`](api:SomeOrg\Module1\Model\ModelOne::anotherMethod()) is no longer passed by reference
        - Parameter `$param2` in [`SomeTrait::anotherMethod()`](api:SomeOrg\Module1\SomeTrait::anotherMethod()) is no longer passed by reference
        - Parameter `$someParam` in [`ModelOne::anotherMethod()`](api:SomeOrg\Module1\Model\ModelOne::anotherMethod()) is now passed by reference
        - Parameter `$string` in [`someGlobalFunctionFour()`](api:someGlobalFunctionFour()) is now passed by reference
        - Property [`PropertyChanges->losesReadOnlyTag`](api:SomeOrg\Module1\PropertyChanges->losesReadOnlyTag) is no longer read-only
        - Property [`PropertyModifiers->readOnlyToPrivateSet`](api:SomeOrg\Module1\PropertyModifiers->readOnlyToPrivateSet) is no longer read-only
        - Parameter `$param2` in [`ModelOne::anotherMethod()`](api:SomeOrg\Module1\Model\ModelOne::anotherMethod()) is now variadic
        - Parameter `$someArg2` in [`someGlobalFunctionTwo()`](api:someGlobalFunctionTwo()) is now variadic
        - Changed default value for config [`ExtensionClass.array_config`](api:SomeOrg\Module1\Extension\ExtensionClass->array_config) - array values have changed
        - Changed default value for parameter `$param2` in [`ModelOne::anotherMethod()`](api:SomeOrg\Module1\Model\ModelOne::anotherMethod()) from `[]` to none
        - Changed default value for parameter `$param` in [`ModelOne::thirdMethod()`](api:SomeOrg\Module1\Model\ModelOne::thirdMethod()) from `null` to none
        - Changed default value for parameter `$param` in [`TypeChanges::newDefault()`](api:SomeOrg\Module1\TypeChanges::newDefault()) from `null` to `new `[`SomeClass`](api:SomeOrg\Module1\SomeClass)`()`
        - Changed default value for parameter `$returnMe` in [`SomeTrait::someMethod()`](api:SomeOrg\Module1\SomeTrait::someMethod()) from `[]` to `null`
        - Changed default value for parameter `$someArg2` in [`someGlobalFunctionTwo()`](api:someGlobalFunctionTwo()) from `false` to none
        - Changed default value for parameter `$string` in [`someGlobalFunctionThree()`](api:someGlobalFunctionThree()) from `null` to none
        - Changed value for enum case [`Level::Low`](api:SomeOrg\Module1\Level::Low) from `1` to `'low'`
        - Changed value for enum case [`Status::Changed`](api:SomeOrg\Module1\Status::Changed) from `'changed'` to `'modified'`
        - `has_one` relation `FourthRelation` in [`ModelOne`](api:SomeOrg\Module1\Model\ModelOne) is no longer multi-relational
        - `has_one` relation `SecondRelation` in [`ModelOne`](api:SomeOrg\Module1\Model\ModelOne) is now multi-relational
        - `has_one` relation `ThirdRelation` in [`ModelOne`](api:SomeOrg\Module1\Model\ModelOne) is no longer multi-relational
        - `many_many` relation `ManyManyOne` in [`ModelOne`](api:SomeOrg\Module1\Model\ModelOne) now uses a "through" model
        - `many_many` relation `ManyManyTwo` in [`ModelOne`](api:SomeOrg\Module1\Model\ModelOne) no longer uses a "through" model
        - The "through" data for `many_many` relation `ManyManyThree` in [`ModelOne`](api:SomeOrg\Module1\Model\ModelOne) has changed

        ### `some-org/module2`

        - Removed deprecated method `SomeOrg\Module2\Something\ClassOne::__construct()`
        - Removed deprecated method `SomeOrg\Module2\Something\ClassOne::__destruct()`
        - Removed deprecated config `SomeOrg\Module2\Something\DataObjectOne.config2`
        - Removed deprecated config `SomeOrg\Module2\Something\DataObjectOne.config3` - this deprecation notice has no version
        - Removed deprecated property `SomeOrg\Module2\Something\ClassOne->property3`
        - Removed deprecated constant `SomeOrg\Module2\Something\ClassOne::CONST_ONE`
        - Changed visibility for method [`ClassOne::methodOne()`](api:SomeOrg\Module2\Something\ClassOne::methodOne()) from `public` to `protected`
        - Changed visibility for method [`ClassOne::methodTwo()`](api:SomeOrg\Module2\Something\ClassOne::methodTwo()) from `protected` to `public`
        - Changed visibility for method [`ClassTwo::someMethod()`](api:SomeOrg\Module2\Something\ClassTwo::someMethod()) from `public` to `protected`
        - Changed visibility for property [`ClassOne->property1`](api:SomeOrg\Module2\Something\ClassOne->property1) from `protected` to `public`
        - Changed return type for method [`ClassOne::methodTwo()`](api:SomeOrg\Module2\Something\ClassOne::methodTwo()) from `void` to `null`
        - Changed return type for method [`ClassTwo::someMethod()`](api:SomeOrg\Module2\Something\ClassTwo::someMethod()) from `array` to `array|null`
        - Changed type of property [`ClassOne->property1`](api:SomeOrg\Module2\Something\ClassOne->property1) from dynamic to `string|null`
        - Changed type of property [`ClassOne->property2`](api:SomeOrg\Module2\Something\ClassOne->property2) from `string|`[`Member`](api:SilverStripe\Security\Member) to `int|`[`Member`](api:SilverStripe\Security\Member)`|null`
        - Changed type of constant [`ClassOne::CONST_TWO`](api:SomeOrg\Module2\Something\ClassOne::CONST_TWO) from `string` to `int`
        - Changed type of parameter `$returnMe` in [`ClassTwo::someMethod()`](api:SomeOrg\Module2\Something\ClassTwo::someMethod()) from `array` to `array|int`
        - Changed type of parameter `$variadicParam` in [`ClassOne::methodTwo()`](api:SomeOrg\Module2\Something\ClassOne::methodTwo()) from dynamic to `array`
        - Method [`ClassOne::methodOne()`](api:SomeOrg\Module2\Something\ClassOne::methodOne()) is now static
        - Method [`ClassTwo::someMethod()`](api:SomeOrg\Module2\Something\ClassTwo::someMethod()) is now static
        - Class [`ClassTwo`](api:SomeOrg\Module2\Something\ClassTwo) is now abstract
        - Method [`ClassTwo::someMethod()`](api:SomeOrg\Module2\Something\ClassTwo::someMethod()) is now abstract
        - Class [`ClassOne`](api:SomeOrg\Module2\Something\ClassOne) is now final and cannot be subclassed
        - Method [`ClassOne::methodFour()`](api:SomeOrg\Module2\Something\ClassOne::methodFour()) now returns its value by reference
        - Method [`ClassOne::methodThree()`](api:SomeOrg\Module2\Something\ClassOne::methodThree()) no longer returns its value by reference
        - Property [`ClassOne->property4`](api:SomeOrg\Module2\Something\ClassOne->property4) is no longer read-only
        - Property [`ClassOne->property5`](api:SomeOrg\Module2\Something\ClassOne->property5) is now read-only
        - Parameter `$variadicParam` in [`ClassOne::methodTwo()`](api:SomeOrg\Module2\Something\ClassOne::methodTwo()) is no longer variadic
        - Changed default value for config [`DataObjectOne.config1`](api:SomeOrg\Module2\Something\DataObjectOne->config1) from `'one'` to `1`
        - Changed default value for config [`DataObjectOne.config4`](api:SomeOrg\Module2\Something\DataObjectOne->config4) from `null` to `4`
        - Changed default value for parameter `$returnMe` in [`ClassTwo::someMethod()`](api:SomeOrg\Module2\Something\ClassTwo::someMethod()) from `[]` to none

        </details>

        MD;
    }
}
