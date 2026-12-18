<?php

namespace SilverStripe\DeprecationChecker\Tests;

use PHPUnit\Framework\TestCase;
use SilverStripe\DeprecationChecker\Compare\BreakingChangesComparer;
use SilverStripe\DeprecationChecker\Parse\CodeBase;
use SilverStripe\DeprecationChecker\Parse\CodeBaseFactory;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Filesystem\Path;

class BreakingChangesComparerTest extends TestCase
{
    private static CodeBase $from;

    private static CodeBase $to;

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
            // We need to include these with some stubs for some of the type checks
            // e.g. checking for the configurable trait on DataObject subclasses.
            'silverstripe/framework' => [
                'type' => 'module',
                'packagist' => 'silverstripe/framework',
            ],
            'silverstripe/cms' => [
                'type' => 'module',
                'packagist' => 'silverstripe/cms',
            ],
        ];
        $factory = new CodeBaseFactory($supportedModules, Path::join(__DIR__, 'fixture-code'));
        BreakingChangesComparerTest::$from = $factory->create(BreakingChangesComparer::FROM);
        BreakingChangesComparerTest::$to = $factory->create(BreakingChangesComparer::TO);
    }

    public function testCompareActions()
    {
        $comparer = new BreakingChangesComparer(new NullOutput());

        // There should be no actions before we've started comparing
        $this->assertEmpty($comparer->getActionsToTake());

        $comparer->compare(BreakingChangesComparerTest::$from, BreakingChangesComparerTest::$to);
        $this->assertEquals($this->getExpectedActions(), $comparer->getActionsToTake(), 'should get expected actions');
    }

    public function testCompareChanges()
    {
        $comparer = new BreakingChangesComparer(new NullOutput());

        // There should be no breaking changes before we've started comparing
        $this->assertEmpty($comparer->getBreakingChanges());

        $comparer->compare(BreakingChangesComparerTest::$from, BreakingChangesComparerTest::$to);
        $this->assertEquals(static::getExpectedChanges(), $comparer->getBreakingChanges(), 'should get expected changes');
    }

    private function getExpectedActions(): array
    {
        return array_replace_recursive($this->getExpectedBaseActions(), $this->getExpectedEnumAndConstantActions());
    }

    private function getExpectedBaseActions(): array
    {
        $removedNotDeprecated = 'This API was removed, but hasn\'t been deprecated.';
        $internalNotDeprecated = 'This API was made @internal, but hasn\'t been deprecated.';
        $fixVersionNumber = 'The version number for this deprecation notice is missing or malformed. Should be in the form "1.2.0".';
        $missingMessage = 'The deprecation annotation is missing a message.';
        return [
            'some-org/module1' => [
                'deprecate' => [
                    'function' => [
                        'someGlobalFunction()' => [
                            'name' => 'someGlobalFunction',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/_config.php',
                            'apiType' => 'function',
                            'message' => $removedNotDeprecated,
                        ],
                    ],
                    'method' => [
                        'SomeOrg\Module1\SomeTrait::thirdMethod()' => [
                            'name' => 'thirdMethod',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/SomeTrait.php',
                            'class' => 'SomeOrg\Module1\SomeTrait',
                            'apiType' => 'method',
                            'message' => $removedNotDeprecated,
                        ],
                    ],
                    'class' => [
                        'SomeOrg\Module1\SomeClass' => [
                            'name' => 'SomeOrg\Module1\SomeClass',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/SomeClass.php',
                            'apiType' => 'class',
                            'message' => $internalNotDeprecated,
                        ],
                        'SomeOrg\Module1\SomeTraitTwo' => [
                            'name' => 'SomeOrg\Module1\SomeTraitTwo',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/SomeTraitTwo.php',
                            'apiType' => 'trait',
                            'message' => $removedNotDeprecated,
                        ],
                    ],
                    'property' => [
                        'SomeOrg\Module1\SomeInterface->someProperty' => [
                            'name' => 'someProperty',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/SomeInterface.php',
                            'class' => 'SomeOrg\Module1\SomeInterface',
                            'apiType' => 'property',
                            'message' => $removedNotDeprecated,
                        ],
                        'SomeOrg\Module1\SomeTrait->wasProtected' => [
                            'name' => 'wasProtected',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/SomeTrait.php',
                            'class' => 'SomeOrg\Module1\SomeTrait',
                            'apiType' => 'property',
                            'message' => $internalNotDeprecated,
                        ],
                        'SomeOrg\Module1\Model\ModelOne->wasProtected' => [
                            'name' => 'wasProtected',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/Model/ModelOne.php',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'apiType' => 'property',
                            'message' => $removedNotDeprecated,
                        ],
                    ],
                    'config' => [
                        'SomeOrg\Module1\Extension\ExtensionClass->has_one' => [
                            'name' => 'has_one',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/Extension/ExtensionClass.php',
                            'class' => 'SomeOrg\Module1\Extension\ExtensionClass',
                            'apiType' => 'config',
                            'message' => $removedNotDeprecated,
                        ],
                        'SomeOrg\Module1\Model\ModelOne->someConfig' => [
                            'name' => 'someConfig',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/Model/ModelOne.php',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'apiType' => 'config',
                            'message' => $internalNotDeprecated,
                        ],
                    ]
                ],
                'fix-deprecation' => [
                    'class' => [
                        'SomeOrg\Module1\SomeClassTwo' => [
                            'name' => 'SomeOrg\Module1\SomeClassTwo',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/SomeClassTwo.php',
                            'apiType' => 'class',
                            'message' => $fixVersionNumber,
                        ],
                    ],
                    'property' => [
                        'SomeOrg\Module1\SomeTrait->someProperty' => [
                            'name' => 'someProperty',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/SomeTrait.php',
                            'class' => 'SomeOrg\Module1\SomeTrait',
                            'apiType' => 'property',
                            'message' => $missingMessage,
                        ],
                    ],
                    'method' => [
                        'SomeOrg\Module1\Model\ModelTwo::moveMethodToExtensionButNot()' => [
                            'name' => 'moveMethodToExtensionButNot',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/Model/ModelTwo.php',
                            'class' => 'SomeOrg\Module1\Model\ModelTwo',
                            'apiType' => 'method',
                            'message' => 'There are multiple deprecation notices for this API.',
                        ],
                    ],
                ],
            ],
            'some-org/module2' => [
                'deprecate' => [
                    'method' => [
                        'SomeOrg\Module2\Something\ClassOne::__construct()' => [
                            'name' => '__construct',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module2/src/Something/ClassOne.php',
                            'class' => 'SomeOrg\Module2\Something\ClassOne',
                            'apiType' => 'method',
                            'message' => $removedNotDeprecated,
                        ],
                        'SomeOrg\Module2\Something\ClassOne::__destruct()' => [
                            'name' => '__destruct',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module2/src/Something/ClassOne.php',
                            'class' => 'SomeOrg\Module2\Something\ClassOne',
                            'apiType' => 'method',
                            'message' => $removedNotDeprecated,
                        ],
                    ],
                    'const' => [
                        'SomeOrg\Module2\Something\ClassOne::CONST_ONE' => [
                            'name' => 'CONST_ONE',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module2/src/Something/ClassOne.php',
                            'class' => 'SomeOrg\Module2\Something\ClassOne',
                            'apiType' => 'constant',
                            'message' => $removedNotDeprecated,
                        ],
                    ],
                    'property' => [
                        'SomeOrg\Module2\Something\ClassOne->property3' => [
                            'name' => 'property3',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module2/src/Something/ClassOne.php',
                            'class' => 'SomeOrg\Module2\Something\ClassOne',
                            'apiType' => 'property',
                            'message' => $removedNotDeprecated,
                        ],
                    ],
                    'config' => [
                        'SomeOrg\Module2\Something\DataObjectOne->config2' => [
                            'name' => 'config2',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module2/src/Something/DataObjectOne.php',
                            'class' => 'SomeOrg\Module2\Something\DataObjectOne',
                            'apiType' => 'config',
                            'message' => $removedNotDeprecated,
                        ],
                    ],
                ],
                'fix-deprecation' => [
                    'config' => [
                        'SomeOrg\Module2\Something\DataObjectOne->config3' => [
                            'name' => 'config3',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module2/src/Something/DataObjectOne.php',
                            'class' => 'SomeOrg\Module2\Something\DataObjectOne',
                            'apiType' => 'config',
                            'message' => $fixVersionNumber,
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Actions for enums, enum cases, and global constants.
     */
    private function getExpectedEnumAndConstantActions(): array
    {
        $removedNotDeprecated = 'This API was removed, but hasn\'t been deprecated.';
        $enumsFile = __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/Enums.php';
        $constantsFile = __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/GlobalConstants.php';
        $internalFile = __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/InternalAndMalformed.php';
        $internalNotDeprecated = 'This API was made @internal, but hasn\'t been deprecated.';
        $fixVersionNumber = 'The version number for this deprecation notice is missing or malformed. Should be in the form "1.2.0".';
        return [
            'some-org/module1' => [
                'fix-deprecation' => [
                    'const' => [
                        'SomeOrg\Module1\MALFORMED_CONST' => [
                            'name' => 'SomeOrg\Module1\MALFORMED_CONST',
                            'file' => $internalFile,
                            'class' => null,
                            'apiType' => 'constant',
                            'message' => $fixVersionNumber,
                        ],
                    ],
                    'case' => [
                        'SomeOrg\Module1\CaseChanges::MalformedCase' => [
                            'name' => 'MalformedCase',
                            'file' => $internalFile,
                            'class' => 'SomeOrg\Module1\CaseChanges',
                            'apiType' => 'enum case',
                            'message' => $fixVersionNumber,
                        ],
                    ],
                ],
                'deprecate' => [
                    'class' => [
                        'SomeOrg\Module1\RemovedEnum' => [
                            'name' => 'SomeOrg\Module1\RemovedEnum',
                            'file' => $enumsFile,
                            'apiType' => 'enum',
                            'message' => $removedNotDeprecated,
                        ],
                    ],
                    'case' => [
                        'SomeOrg\Module1\CaseChanges::BecomesInternal' => [
                            'name' => 'BecomesInternal',
                            'file' => $internalFile,
                            'class' => 'SomeOrg\Module1\CaseChanges',
                            'apiType' => 'enum case',
                            'message' => $internalNotDeprecated,
                        ],
                        'SomeOrg\Module1\Status::Gone' => [
                            'name' => 'Gone',
                            'file' => $enumsFile,
                            'class' => 'SomeOrg\Module1\Status',
                            'apiType' => 'enum case',
                            'message' => $removedNotDeprecated,
                        ],
                    ],
                    'const' => [
                        'SomeOrg\Module1\BECOMES_INTERNAL_CONST' => [
                            'name' => 'SomeOrg\Module1\BECOMES_INTERNAL_CONST',
                            'file' => $internalFile,
                            'class' => null,
                            'apiType' => 'constant',
                            'message' => $internalNotDeprecated,
                        ],
                        'SomeOrg\Module1\REMOVED_UNDEPRECATED_CONST' => [
                            'name' => 'SomeOrg\Module1\REMOVED_UNDEPRECATED_CONST',
                            'file' => $constantsFile,
                            'class' => null,
                            'apiType' => 'constant',
                            'message' => $removedNotDeprecated,
                        ],
                        'REMOVED_UNDEPRECATED_DEFINE' => [
                            'name' => 'REMOVED_UNDEPRECATED_DEFINE',
                            'file' => $constantsFile,
                            'class' => null,
                            'apiType' => 'constant',
                            'message' => $removedNotDeprecated,
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Note this is public and static so it can be reused by RendererTest
     */
    public static function getExpectedChanges(): array
    {
        return array_replace_recursive(static::getExpectedBaseChanges(), static::getExpectedNewApiChanges());
    }

    private static function getExpectedBaseChanges(): array
    {
        return [
            'some-org/module1' => [
                'returnByRef' => [
                    'function' => [
                        'someGlobalFunctionFive()' => [
                            'name' => 'someGlobalFunctionFive',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/_config.php',
                            'apiType' => 'function',
                            'isNow' => false,
                        ],
                        'someGlobalFunctionSix()' => [
                            'name' => 'someGlobalFunctionSix',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/_config.php',
                            'apiType' => 'function',
                            'isNow' => true,
                        ],
                    ],
                ],
                'passByRef' => [
                    'param' => [
                        'someGlobalFunctionFour($string)' => [
                            'name' => 'string',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/_config.php',
                            'function' => 'someGlobalFunctionFour',
                            'method' => null,
                            'class' => null,
                            'apiType' => 'parameter',
                            'isNow' => true,
                        ],
                        'SomeOrg\Module1\SomeTrait::anotherMethod(($param2)' => [
                            'name' => 'param2',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/SomeTrait.php',
                            'function' => null,
                            'method' => 'anotherMethod',
                            'class' => 'SomeOrg\Module1\SomeTrait',
                            'apiType' => 'parameter',
                            'isNow' => false,
                        ],
                        'SomeOrg\Module1\Model\ModelOne::anotherMethod(($param)' => [
                            'name' => 'someParam',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/Model/ModelOne.php',
                            'function' => null,
                            'method' => 'anotherMethod',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'apiType' => 'parameter',
                            'isNow' => true,
                        ],
                        'SomeOrg\Module1\Model\ModelOne::anotherMethod(($param2)' => [
                            'name' => 'param2',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/Model/ModelOne.php',
                            'function' => null,
                            'method' => 'anotherMethod',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'apiType' => 'parameter',
                            'isNow' => false,
                        ],
                    ],
                ],
                'returnType' => [
                    'function' => [
                        'someGlobalFunctionThree()' => [
                            'name' => 'someGlobalFunctionThree',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/_config.php',
                            'apiType' => 'function',
                            'from' => 'bool|null',
                            'to' => 'null',
                        ],
                    ],
                    'method' => [
                        'SomeOrg\Module1\SomeInterface::thirdMethod()' => [
                            'name' => 'thirdMethod',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/SomeInterface.php',
                            'class' => 'SomeOrg\Module1\SomeInterface',
                            'apiType' => 'method',
                            'from' => '',
                            'to' => 'void',
                        ],
                        'SomeOrg\Module1\SomeTrait::someMethod()' => [
                            'name' => 'someMethod',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/SomeTrait.php',
                            'class' => 'SomeOrg\Module1\SomeTrait',
                            'apiType' => 'method',
                            'from' => 'array',
                            'to' => 'array|null',
                        ],
                        'SomeOrg\Module1\Model\ModelOne::someMethod()' => [
                            'name' => 'someMethod',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/Model/ModelOne.php',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'apiType' => 'method',
                            'from' => 'array',
                            'to' => 'string|int',
                        ],
                        'SomeOrg\Module1\Model\ModelOne::anotherMethod()' => [
                            'name' => 'anotherMethod',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/Model/ModelOne.php',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'apiType' => 'method',
                            'from' => '',
                            'to' => 'bool|SilverStripe\ORM\DataObject',
                        ],
                        'SomeOrg\Module1\Model\ModelOne::thirdMethod()' => [
                            'name' => 'thirdMethod',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/Model/ModelOne.php',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'apiType' => 'method',
                            'from' => '',
                            'to' => 'array',
                        ],
                        'SomeOrg\Module1\Model\ModelTwo::moveMethodToExtension()' => [
                            'name' => 'moveMethodToExtension',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/Model/ModelTwo.php',
                            'class' => 'SomeOrg\Module1\Model\ModelTwo',
                            'apiType' => 'method',
                            'from' => '',
                            'to' => 'void',
                        ],
                        'SomeOrg\Module1\TypeChanges::movedClassReturn()' => [
                            'name' => 'movedClassReturn',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/TypeChanges.php',
                            'class' => 'SomeOrg\Module1\TypeChanges',
                            'apiType' => 'method',
                            'from' => 'SomeOrg\\Module1\\Old\\Widget',
                            'to' => 'SomeOrg\\Module1\\New\\Widget',
                        ],
                        'SomeOrg\Module1\TypeChanges::selfToStatic()' => [
                            'name' => 'selfToStatic',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/TypeChanges.php',
                            'class' => 'SomeOrg\Module1\TypeChanges',
                            'apiType' => 'method',
                            'from' => 'self',
                            'to' => 'static',
                        ],
                        'SomeOrg\Module1\TypeChanges::dnfType()' => [
                            'name' => 'dnfType',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/TypeChanges.php',
                            'class' => 'SomeOrg\Module1\TypeChanges',
                            'apiType' => 'method',
                            'from' => '(SomeOrg\\Module1\\SomeInterface&Countable)|null',
                            'to' => '(SomeOrg\\Module1\\SomeClass&SomeOrg\\Module1\\SomeInterface)|null',
                        ],
                    ],
                ],
                'static' => [
                    'method' => [
                        'SomeOrg\Module1\SomeInterface::thirdMethod()' => [
                            'name' => 'thirdMethod',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/SomeInterface.php',
                            'class' => 'SomeOrg\Module1\SomeInterface',
                            'apiType' => 'method',
                            'isNow' => false,
                        ],
                        'SomeOrg\Module1\SomeTrait::anotherMethod()' => [
                            'name' => 'anotherMethod',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/SomeTrait.php',
                            'class' => 'SomeOrg\Module1\SomeTrait',
                            'apiType' => 'method',
                            'isNow' => true,
                        ],
                        'SomeOrg\Module1\Model\ModelOne::someMethod()' => [
                            'name' => 'someMethod',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/Model/ModelOne.php',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'apiType' => 'method',
                            'isNow' => true,
                        ],
                    ],
                ],
                'type' => [
                    'param' => [
                        'someGlobalFunctionTwo($someArg2)' => [
                            'name' => 'someArg2',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/_config.php',
                            'function' => 'someGlobalFunctionTwo',
                            'method' => null,
                            'class' => null,
                            'apiType' => 'parameter',
                            'from' => 'bool',
                            'to' => '',
                        ],
                        'someGlobalFunctionFour($string)' => [
                            'name' => 'string',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/_config.php',
                            'function' => 'someGlobalFunctionFour',
                            'method' => null,
                            'class' => null,
                            'apiType' => 'parameter',
                            'from' => 'string',
                            'to' => 'int|null',
                        ],
                        'SomeOrg\Module1\Model\ModelOne::anotherMethod(($param)' => [
                            'name' => 'someParam',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/Model/ModelOne.php',
                            'function' => null,
                            'method' => 'anotherMethod',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'apiType' => 'parameter',
                            'from' => '',
                            'to' => 'array|null',
                        ],
                        'SomeOrg\Module1\Model\ModelOne::anotherMethod(($param2)' => [
                            'name' => 'param2',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/Model/ModelOne.php',
                            'function' => null,
                            'method' => 'anotherMethod',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'apiType' => 'parameter',
                            'from' => 'array',
                            'to' => '',
                        ],
                        'SomeOrg\Module1\Model\ModelOne::fourthMethod(($changeType)' => [
                            'name' => 'changeType',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/Model/ModelOne.php',
                            'function' => null,
                            'method' => 'fourthMethod',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'apiType' => 'parameter',
                            'from' => 'string',
                            'to' => 'int|null',
                        ],
                        'SomeOrg\Module1\TypeChanges::movedClassParam(($param)' => [
                            'name' => 'param',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/TypeChanges.php',
                            'function' => null,
                            'method' => 'movedClassParam',
                            'class' => 'SomeOrg\Module1\TypeChanges',
                            'apiType' => 'parameter',
                            'from' => 'SomeOrg\\Module1\\Old\\Widget',
                            'to' => 'SomeOrg\\Module1\\New\\Widget',
                        ],
                    ],
                    'property' => [
                        'SomeOrg\Module1\Model\ModelOne->someProperty' => [
                            'name' => 'someProperty',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/Model/ModelOne.php',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'apiType' => 'property',
                            'from' => 'bool',
                            'to' => 'string',
                        ],
                    ],
                    'db' => [
                        'SomeOrg\Module1\Extension\ExtensionClass.db-FromExtensionDB' => [
                            'name' => 'FromExtensionDB',
                            'class' => 'SomeOrg\Module1\Extension\ExtensionClass',
                            'apiType' => 'database field',
                            'from' => "'Boolean(true)'",
                            'to' => "'Boolean(false)'",
                        ],
                        'SomeOrg\Module1\Model\ModelOne.db-FieldTwo' => [
                            'name' => 'FieldTwo',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'apiType' => 'database field',
                            'from' => '\'Enum("Red,Blue,Green","Blue")\'',
                            'to' => '\'Enum("Red,Blue,Green","Red")\'',
                        ],
                        'SomeOrg\Module1\Model\ModelTwo.db-FromExtensionDB' => [
                            'name' => 'FromExtensionDB',
                            'class' => 'SomeOrg\Module1\Model\ModelTwo',
                            'apiType' => 'database field',
                            'from' => "'Boolean(true)'",
                            'to' => "'Boolean(false)'",
                        ],
                        'SomeOrg\Module1\Model\ModelTwo.db-MoveToExtension' => [
                            'name' => 'MoveToExtension',
                            'class' => 'SomeOrg\Module1\Model\ModelTwo',
                            'apiType' => 'database field',
                            'from' => "'HTMLText'",
                            'to' => "'Varchar'",
                        ],
                    ],
                    'fixed_fields' => [
                        'SomeOrg\Module1\Model\ModelOne.fixed_fields-SomeField' => [
                            'name' => 'SomeField',
                            'apiType' => 'fixed database field',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'from' => '\'SomeSpec\'',
                            'to' => '\'SomeChangedSpec\'',
                        ],
                    ],
                    'has_one' => [
                        'SomeOrg\Module1\Model\ModelOne.has_one-ThirdRelation' => [
                            'name' => 'ThirdRelation',
                            'apiType' => '`has_one` relation',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'from' => 'SilverStripe\ORM\DataObject',
                            'to' => 'SilverStripe\Security\Member',
                        ],
                    ],
                    'has_many' => [
                        'SomeOrg\Module1\Extension\ExtensionClassTwo.has_many-FromExtensionHasMany' => [
                            'name' => 'FromExtensionHasMany',
                            'class' => 'SomeOrg\Module1\Extension\ExtensionClassTwo',
                            'apiType' => '`has_many` relation',
                            'from' => 'SomeOrg\Module1\Model\ModelOne',
                            'to' => 'SomeOrg\Module1\Model\ModelTwo',
                        ],
                        'SomeOrg\Module1\Model\ModelOne.has_many-HasManyTwo' => [
                            'name' => 'HasManyTwo',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'apiType' => '`has_many` relation',
                            'from' => '\'SomeOrg\Module1\Model\ModelTwo.SomeRelation\'',
                            'to' => '\'SomeOrg\Module1\Model\ModelTwo.SomeOtherRelation\'',
                        ],
                        'SomeOrg\Module1\Model\ModelOne.has_many-HasManyThree' => [
                            'name' => 'HasManyThree',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'apiType' => '`has_many` relation',
                            'from' => '\'SomeOrg\Module1\Model\ModelOne.FirstRelation\'',
                            'to' => 'SilverStripe\ORM\DataObject',
                        ],
                        'SomeOrg\Module1\Model\ModelTwo.has_many-FromExtensionHasMany' => [
                            'name' => 'FromExtensionHasMany',
                            'class' => 'SomeOrg\Module1\Model\ModelTwo',
                            'apiType' => '`has_many` relation',
                            'from' => 'SomeOrg\Module1\Model\ModelOne',
                            'to' => 'SomeOrg\Module1\Model\ModelTwo',
                        ],
                    ],
                    'belongs_to' => [
                        'SomeOrg\Module1\Model\ModelOne.belongs_to-BelongsToOne' => [
                            'name' => 'BelongsToOne',
                            'apiType' => '`belongs_to` relation',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'from' => '\'SilverStripe\Security\Member.SomeRelation\'',
                            'to' => 'SilverStripe\Security\Member',
                        ],
                    ],
                    'belongs_many_many' => [
                        'SomeOrg\Module1\Model\ModelOne.belongs_many_many-BelongsManyTwo' => [
                            'name' => 'BelongsManyTwo',
                            'apiType' => '`belongs_many_many` relation',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'from' => 'SomeOrg\Module1\Model\ModelTwo',
                            'to' => '\'SomeOrg\Module1\Model\ModelOne.SomeRelation\'',
                        ],
                    ],
                ],
                'renamed' => [
                    'param' => [
                        'someGlobalFunctionThree($stringRenamed)' => [
                            'name' => 'string',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/_config.php',
                            'function' => 'someGlobalFunctionThree',
                            'method' => null,
                            'class' => null,
                            'apiType' => 'parameter',
                            'from' => 'string',
                            'to' => 'stringRenamed',
                        ],
                        'SomeOrg\Module1\SomeInterface::anotherMethod(($someOtherParam)' => [
                            'name' => 'someParam',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/SomeInterface.php',
                            'function' => null,
                            'method' => 'anotherMethod',
                            'class' => 'SomeOrg\Module1\SomeInterface',
                            'apiType' => 'parameter',
                            'from' => 'someParam',
                            'to' => 'someOtherParam',
                        ],
                        'SomeOrg\Module1\SomeTrait::someMethod(($return)' => [
                            'name' => 'returnMe',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/SomeTrait.php',
                            'function' => null,
                            'method' => 'someMethod',
                            'class' => 'SomeOrg\Module1\SomeTrait',
                            'apiType' => 'parameter',
                            'from' => 'returnMe',
                            'to' => 'return',
                        ],
                        'SomeOrg\Module1\Model\ModelOne::anotherMethod(($param)' => [
                            'name' => 'someParam',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/Model/ModelOne.php',
                            'function' => null,
                            'method' => 'anotherMethod',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'apiType' => 'parameter',
                            'from' => 'someParam',
                            'to' => 'param',
                        ],
                    ],
                ],
                'default' => [
                    'param' => [
                        'someGlobalFunctionThree($stringRenamed)' => [
                            'name' => 'string',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/_config.php',
                            'function' => 'someGlobalFunctionThree',
                            'method' => null,
                            'class' => null,
                            'apiType' => 'parameter',
                            'from' => 'null',
                            'to' => null,
                        ],
                        'someGlobalFunctionTwo($someArg2)' => [
                            'name' => 'someArg2',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/_config.php',
                            'function' => 'someGlobalFunctionTwo',
                            'method' => null,
                            'class' => null,
                            'apiType' => 'parameter',
                            'from' => 'false',
                            'to' => null,
                        ],
                        'SomeOrg\Module1\TypeChanges::newDefault(($param)' => [
                            'name' => 'param',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/TypeChanges.php',
                            'function' => null,
                            'method' => 'newDefault',
                            'class' => 'SomeOrg\Module1\TypeChanges',
                            'apiType' => 'parameter',
                            'from' => 'null',
                            'to' => 'new SomeOrg\Module1\SomeClass()',
                        ],
                        'SomeOrg\Module1\SomeTrait::someMethod(($return)' => [
                            'name' => 'returnMe',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/SomeTrait.php',
                            'function' => null,
                            'method' => 'someMethod',
                            'class' => 'SomeOrg\Module1\SomeTrait',
                            'apiType' => 'parameter',
                            'from' => '[]',
                            'to' => 'null',
                        ],
                        'SomeOrg\Module1\Model\ModelOne::anotherMethod(($param2)' => [
                            'name' => 'param2',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/Model/ModelOne.php',
                            'function' => null,
                            'method' => 'anotherMethod',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'apiType' => 'parameter',
                            'from' => '[]',
                            'to' => null,
                        ],
                        'SomeOrg\Module1\Model\ModelOne::thirdMethod(($param)' => [
                            'name' => 'param',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/Model/ModelOne.php',
                            'function' => null,
                            'method' => 'thirdMethod',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'apiType' => 'parameter',
                            'from' => 'null',
                            'to' => null,
                        ],
                    ],
                ],
                'new' => [
                    'param' => [
                        'someGlobalFunctionThree($newArg)' => [
                            'name' => 'newArg',
                            'hint' => 'bool',
                            'function' => 'someGlobalFunctionThree',
                            'method' => null,
                            'class' => null,
                            'apiType' => 'parameter',
                        ],
                        'SomeOrg\Module1\SomeInterface::someMethod(($anotherParam)' => [
                            'name' => 'anotherParam',
                            'hint' => '',
                            'function' => null,
                            'method' => 'someMethod',
                            'class' => 'SomeOrg\Module1\SomeInterface',
                            'apiType' => 'parameter',
                        ],
                        'SomeOrg\Module1\SomeTrait::someMethod(($param2)' => [
                            'name' => 'param2',
                            'hint' => '',
                            'function' => null,
                            'method' => 'someMethod',
                            'class' => 'SomeOrg\Module1\SomeTrait',
                            'apiType' => 'parameter',
                        ],
                    ],
                ],
                'variadic' => [
                    'param' => [
                        'someGlobalFunctionTwo($someArg2)' => [
                            'name' => 'someArg2',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/_config.php',
                            'function' => 'someGlobalFunctionTwo',
                            'method' => null,
                            'class' => null,
                            'apiType' => 'parameter',
                            'isNow' => true,
                        ],
                        'SomeOrg\Module1\Model\ModelOne::anotherMethod(($param2)' => [
                            'name' => 'param2',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/Model/ModelOne.php',
                            'function' => null,
                            'method' => 'anotherMethod',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'apiType' => 'parameter',
                            'isNow' => true,
                        ],
                    ],
                ],
                'default-array' => [
                    'config' => [
                        'SomeOrg\Module1\Extension\ExtensionClass->array_config' => [
                            'name' => 'array_config',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/Extension/ExtensionClass.php',
                            'class' => 'SomeOrg\Module1\Extension\ExtensionClass',
                            'apiType' => 'config',
                        ],
                    ],
                ],
                'removed' => [
                    'function' => [
                        'someGlobalFunction()' => [
                            'name' => 'someGlobalFunction',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/_config.php',
                            'apiType' => 'function',
                            'message' => '',
                        ],
                    ],
                    'method' => [
                        'SomeOrg\Module1\Model\ModelTwo::moveMethodToExtensionButNot()' => [
                            'name' => 'moveMethodToExtensionButNot',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/Model/ModelTwo.php',
                            'class' => 'SomeOrg\Module1\Model\ModelTwo',
                            'apiType' => 'method',
                            'message' => '',
                        ],
                        'SomeOrg\Module1\SomeTrait::thirdMethod()' => [
                            'name' => 'thirdMethod',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/SomeTrait.php',
                            'class' => 'SomeOrg\Module1\SomeTrait',
                            'apiType' => 'method',
                            'message' => '',
                        ],
                        'SomeOrg\Module1\TypeChanges::removedWithLinks()' => [
                            'name' => 'removedWithLinks',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/TypeChanges.php',
                            'class' => 'SomeOrg\Module1\TypeChanges',
                            'apiType' => 'method',
                            'message' => 'Use SomeOrg\Module1\someFunction() or SomeOrg\Module1\SomeInterface::anotherMethod() instead',
                        ],
                    ],
                    'class' => [
                        'SomeOrg\Module1\SomeClassTwo' => [
                            'name' => 'SomeOrg\Module1\SomeClassTwo',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/SomeClassTwo.php',
                            'apiType' => 'class',
                            'message' => '1.2 Version number format is wrong!!',
                        ],
                        'SomeOrg\Module1\SomeInterfaceTwo' => [
                            'name' => 'SomeOrg\Module1\SomeInterfaceTwo',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/SomeInterfaceTwo.php',
                            'apiType' => 'interface',
                            'message' => 'This interface has been deprecated, hurray!',
                        ],
                        'SomeOrg\Module1\SomeTraitTwo' => [
                            'name' => 'SomeOrg\Module1\SomeTraitTwo',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/SomeTraitTwo.php',
                            'apiType' => 'trait',
                            'message' => '',
                        ],
                    ],
                    'has_one' => [
                        'SomeOrg\Module1\Extension\ExtensionClass.has_one-FromExtensionHasOne' => [
                            'name' => 'FromExtensionHasOne',
                            'apiType' => '`has_one` relation',
                            'class' => 'SomeOrg\Module1\Extension\ExtensionClass',
                        ],
                        'SomeOrg\Module1\Extension\ExtensionClassTwo.has_one-FromExtensionHasOne' => [
                            'name' => 'FromExtensionHasOne',
                            'apiType' => '`has_one` relation',
                            'class' => 'SomeOrg\Module1\Extension\ExtensionClassTwo',
                        ],
                        'SomeOrg\Module1\Model\ModelOne.has_one-FirstRelation' => [
                            'name' => 'FirstRelation',
                            'apiType' => '`has_one` relation',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                        ],
                        'SomeOrg\Module1\Model\ModelTwo.has_one-FromExtensionHasOne' => [
                            'name' => 'FromExtensionHasOne',
                            'apiType' => '`has_one` relation',
                            'class' => 'SomeOrg\Module1\Model\ModelTwo',
                        ],
                    ],
                    'property' => [
                        'SomeOrg\Module1\SomeInterface->someProperty' => [
                            'name' => 'someProperty',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/SomeInterface.php',
                            'class' => 'SomeOrg\Module1\SomeInterface',
                            'apiType' => 'property',
                            'message' => '',
                        ],
                        'SomeOrg\Module1\SomeTrait->someProperty' => [
                            'name' => 'someProperty',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/SomeTrait.php',
                            'class' => 'SomeOrg\Module1\SomeTrait',
                            'apiType' => 'property',
                            'message' => '',
                        ],
                        'SomeOrg\Module1\Model\ModelOne->wasProtected' => [
                            'name' => 'wasProtected',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/Model/ModelOne.php',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'apiType' => 'property',
                            'message' => '',
                        ],
                    ],
                    'param' => [
                        'SomeOrg\Module1\SomeInterface::anotherMethod(($param2)' => [
                            'name' => 'param2',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/SomeInterface.php',
                            'function' => null,
                            'method' => 'anotherMethod',
                            'class' => 'SomeOrg\Module1\SomeInterface',
                            'apiType' => 'parameter',
                            'message' => '',
                        ],
                        'SomeOrg\Module1\Model\ModelOne::someMethod(($returnMe)' => [
                            'name' => 'returnMe',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/Model/ModelOne.php',
                            'function' => null,
                            'method' => 'someMethod',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'apiType' => 'parameter',
                            'message' => '',
                        ],
                    ],
                    'config' => [
                        'SomeOrg\Module1\Extension\ExtensionClass->has_one' => [
                            'name' => 'has_one',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/Extension/ExtensionClass.php',
                            'class' => 'SomeOrg\Module1\Extension\ExtensionClass',
                            'apiType' => 'config',
                            'message' => '',
                        ],
                        'SomeOrg\Module1\Extension\ExtensionClassTwo->has_one' => [
                            'name' => 'has_one',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/Extension/ExtensionClassTwo.php',
                            'class' => 'SomeOrg\Module1\Extension\ExtensionClassTwo',
                            'apiType' => 'config',
                            'message' => 'Will be replaced with SomeOrg\Module1\Extension\ExtensionClass.has_one in a future major release',
                        ],
                        'SomeOrg\Module1\Model\ModelOne->someConfig' => [
                            'name' => 'someConfig',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/Model/ModelOne.php',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'apiType' => 'config',
                            'message' => '',
                        ],
                    ],
                    'db' => [
                        'SomeOrg\Module1\Model\ModelOne.db-FieldOne' => [
                            'name' => 'FieldOne',
                            'apiType' => 'database field',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                        ],
                    ],
                    'belongs_to' => [
                        'SomeOrg\Module1\Model\ModelOne.belongs_to-BelongsToTwo' => [
                            'name' => 'BelongsToTwo',
                            'apiType' => '`belongs_to` relation',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                        ],
                    ],
                    'belongs_many_many' => [
                        'SomeOrg\Module1\Model\ModelOne.belongs_many_many-BelongsManyOne' => [
                            'name' => 'BelongsManyOne',
                            'apiType' => '`belongs_many_many` relation',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                        ],
                    ],
                    'has_many' => [
                        'SomeOrg\Module1\Model\ModelOne.has_many-HasManyOne' => [
                            'name' => 'HasManyOne',
                            'apiType' => '`has_many` relation',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                        ],
                    ],
                    'many_many' => [
                        'SomeOrg\Module1\Model\ModelOne.many_many-ManyManyFour' => [
                            'name' => 'ManyManyFour',
                            'apiType' => '`many_many` relation',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                        ],
                    ],
                ],
                'internal' => [
                    'class' => [
                        'SomeOrg\Module1\SomeClass' => [
                            'name' => 'SomeOrg\Module1\SomeClass',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/SomeClass.php',
                            'apiType' => 'class',
                            'message' => '',
                        ],
                    ],
                    'property' => [
                        'SomeOrg\Module1\SomeTrait->wasProtected' => [
                            'name' => 'wasProtected',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/SomeTrait.php',
                            'class' => 'SomeOrg\Module1\SomeTrait',
                            'apiType' => 'property',
                            'message' => '',
                        ],
                    ],
                ],
                'visibility' => [
                    'method' => [
                        'SomeOrg\Module1\SomeTrait::anotherMethod()' => [
                            'name' => 'anotherMethod',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/SomeTrait.php',
                            'class' => 'SomeOrg\Module1\SomeTrait',
                            'apiType' => 'method',
                            'from' => 'public',
                            'to' => 'protected',
                        ],
                    ],
                ],
                'abstract' => [
                    'class' => [
                        'SomeOrg\Module1\Model\ModelOne' => [
                            'name' => 'SomeOrg\Module1\Model\ModelOne',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/Model/ModelOne.php',
                            'apiType' => 'class',
                        ],
                    ],
                    'method' => [
                        'SomeOrg\Module1\SomeTrait::anotherMethod()' => [
                            'name' => 'anotherMethod',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/SomeTrait.php',
                            'class' => 'SomeOrg\Module1\SomeTrait',
                            'apiType' => 'method',
                        ],
                        'SomeOrg\Module1\Model\ModelOne::someMethod()' => [
                            'name' => 'someMethod',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/Model/ModelOne.php',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'apiType' => 'method',
                        ],
                    ],
                ],
                'multirelational' => [
                    'has_one' => [
                        'SomeOrg\Module1\Model\ModelOne.has_one-SecondRelation' => [
                            'name' => 'SecondRelation',
                            'apiType' => '`has_one` relation',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'isNow' => true,
                        ],
                        'SomeOrg\Module1\Model\ModelOne.has_one-ThirdRelation' => [
                            'name' => 'ThirdRelation',
                            'apiType' => '`has_one` relation',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'isNow' => false,
                        ],
                        'SomeOrg\Module1\Model\ModelOne.has_one-FourthRelation' => [
                            'name' => 'FourthRelation',
                            'apiType' => '`has_one` relation',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'isNow' => false,
                        ],
                    ],
                ],
                'through' => [
                    'many_many' => [
                        'SomeOrg\Module1\Model\ModelOne.many_many-ManyManyOne' => [
                            'name' => 'ManyManyOne',
                            'apiType' => '`many_many` relation',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'isNow' => true,
                        ],
                        'SomeOrg\Module1\Model\ModelOne.many_many-ManyManyTwo' => [
                            'name' => 'ManyManyTwo',
                            'apiType' => '`many_many` relation',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                            'isNow' => false,
                        ],
                    ],
                ],
                'through-data' => [
                    'many_many' => [
                        'SomeOrg\Module1\Model\ModelOne.many_many-ManyManyThree' => [
                            'name' => 'ManyManyThree',
                            'apiType' => '`many_many` relation',
                            'class' => 'SomeOrg\Module1\Model\ModelOne',
                        ],
                    ],
                ],
            ],
            'some-org/module2' => [
                'returnByRef' => [
                    'method' => [
                        'SomeOrg\Module2\Something\ClassOne::methodThree()' => [
                            'name' => 'methodThree',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module2/src/Something/ClassOne.php',
                            'class' => 'SomeOrg\Module2\Something\ClassOne',
                            'apiType' => 'method',
                            'isNow' => false,
                        ],
                        'SomeOrg\Module2\Something\ClassOne::methodFour()' => [
                            'name' => 'methodFour',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module2/src/Something/ClassOne.php',
                            'class' => 'SomeOrg\Module2\Something\ClassOne',
                            'apiType' => 'method',
                            'isNow' => true,
                        ],
                    ],
                ],
                'type' => [
                    'const' => [
                        'SomeOrg\Module2\Something\ClassOne::CONST_TWO' => [
                            'name' => 'CONST_TWO',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module2/src/Something/ClassOne.php',
                            'class' => 'SomeOrg\Module2\Something\ClassOne',
                            'apiType' => 'constant',
                            'from' => 'string',
                            'to' => 'int',
                        ],
                    ],
                    'property' => [
                        'SomeOrg\Module2\Something\ClassOne->property1' => [
                            'name' => 'property1',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module2/src/Something/ClassOne.php',
                            'class' => 'SomeOrg\Module2\Something\ClassOne',
                            'apiType' => 'property',
                            'from' => '',
                            'to' => 'string|null',
                        ],
                        'SomeOrg\Module2\Something\ClassOne->property2' => [
                            'name' => 'property2',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module2/src/Something/ClassOne.php',
                            'class' => 'SomeOrg\Module2\Something\ClassOne',
                            'apiType' => 'property',
                            'from' => 'string|SilverStripe\Security\Member',
                            'to' => 'int|SilverStripe\Security\Member|null',
                        ],
                    ],
                    'param' => [
                        'SomeOrg\Module2\Something\ClassOne::methodTwo(($variadicParam)' => [
                            'name' => 'variadicParam',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module2/src/Something/ClassOne.php',
                            'function' => null,
                            'method' => 'methodTwo',
                            'class' => 'SomeOrg\Module2\Something\ClassOne',
                            'apiType' => 'parameter',
                            'from' => '',
                            'to' => 'array',
                        ],
                        'SomeOrg\Module2\Something\ClassTwo::someMethod(($returnMe)' => [
                            'name' => 'returnMe',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module2/src/Something/ClassTwo.php',
                            'function' => null,
                            'method' => 'someMethod',
                            'class' => 'SomeOrg\Module2\Something\ClassTwo',
                            'apiType' => 'parameter',
                            'from' => 'array',
                            'to' => 'array|int',
                        ],
                    ]
                ],
                'removed' => [
                    'method' => [
                        'SomeOrg\Module2\Something\ClassOne::__construct()' => [
                            'name' => '__construct',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module2/src/Something/ClassOne.php',
                            'class' => 'SomeOrg\Module2\Something\ClassOne',
                            'apiType' => 'method',
                            'message' => '',
                        ],
                        'SomeOrg\Module2\Something\ClassOne::__destruct()' => [
                            'name' => '__destruct',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module2/src/Something/ClassOne.php',
                            'class' => 'SomeOrg\Module2\Something\ClassOne',
                            'apiType' => 'method',
                            'message' => '',
                        ],
                    ],
                    'property' => [
                        'SomeOrg\Module2\Something\ClassOne->property3' => [
                            'name' => 'property3',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module2/src/Something/ClassOne.php',
                            'class' => 'SomeOrg\Module2\Something\ClassOne',
                            'apiType' => 'property',
                            'message' => '',
                        ],
                    ],
                    'config' => [
                        'SomeOrg\Module2\Something\DataObjectOne->config2' => [
                            'name' => 'config2',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module2/src/Something/DataObjectOne.php',
                            'class' => 'SomeOrg\Module2\Something\DataObjectOne',
                            'apiType' => 'config',
                            'message' => '',
                        ],
                        'SomeOrg\Module2\Something\DataObjectOne->config3' => [
                            'name' => 'config3',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module2/src/Something/DataObjectOne.php',
                            'class' => 'SomeOrg\Module2\Something\DataObjectOne',
                            'apiType' => 'config',
                            'message' => 'This deprecation notice has no version',
                        ],
                    ],
                    'const' => [
                        'SomeOrg\Module2\Something\ClassOne::CONST_ONE' => [
                            'name' => 'CONST_ONE',
                            'file' => __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module2/src/Something/ClassOne.php',
                            'class' => 'SomeOrg\Module2\Something\ClassOne',
                            'apiType' => 'constant',
                            'message' => '',
                        ],
                    ],
                ],
                'visibility' => [
                    'property' => [
                        'SomeOrg\Module2\Something\ClassOne->property1' => [
                            'name' => 'property1',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module2/src/Something/ClassOne.php',
                            'class' => 'SomeOrg\Module2\Something\ClassOne',
                            'apiType' => 'property',
                            'from' => 'protected',
                            'to' => 'public',
                        ],
                    ],
                    'method' => [
                        'SomeOrg\Module2\Something\ClassOne::methodOne()' => [
                            'name' => 'methodOne',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module2/src/Something/ClassOne.php',
                            'class' => 'SomeOrg\Module2\Something\ClassOne',
                            'apiType' => 'method',
                            'from' => 'public',
                            'to' => 'protected',
                        ],
                        'SomeOrg\Module2\Something\ClassOne::methodTwo()' => [
                            'name' => 'methodTwo',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module2/src/Something/ClassOne.php',
                            'class' => 'SomeOrg\Module2\Something\ClassOne',
                            'apiType' => 'method',
                            'from' => 'protected',
                            'to' => 'public',
                        ],
                        'SomeOrg\Module2\Something\ClassTwo::someMethod()' => [
                            'name' => 'someMethod',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module2/src/Something/ClassTwo.php',
                            'class' => 'SomeOrg\Module2\Something\ClassTwo',
                            'apiType' => 'method',
                            'from' => 'public',
                            'to' => 'protected',
                        ],
                    ],
                ],
                'returnType' => [
                    'method' => [
                        'SomeOrg\Module2\Something\ClassOne::methodTwo()' => [
                            'name' => 'methodTwo',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module2/src/Something/ClassOne.php',
                            'class' => 'SomeOrg\Module2\Something\ClassOne',
                            'apiType' => 'method',
                            'from' => 'void',
                            'to' => 'null',
                        ],
                        'SomeOrg\Module2\Something\ClassTwo::someMethod()' => [
                            'name' => 'someMethod',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module2/src/Something/ClassTwo.php',
                            'class' => 'SomeOrg\Module2\Something\ClassTwo',
                            'apiType' => 'method',
                            'from' => 'array',
                            'to' => 'array|null',
                        ],
                    ],
                ],
                'static' => [
                    'method' => [
                        'SomeOrg\Module2\Something\ClassOne::methodOne()' => [
                            'name' => 'methodOne',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module2/src/Something/ClassOne.php',
                            'class' => 'SomeOrg\Module2\Something\ClassOne',
                            'apiType' => 'method',
                            'isNow' => true,
                        ],
                        'SomeOrg\Module2\Something\ClassTwo::someMethod()' => [
                            'name' => 'someMethod',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module2/src/Something/ClassTwo.php',
                            'class' => 'SomeOrg\Module2\Something\ClassTwo',
                            'apiType' => 'method',
                            'isNow' => true,
                        ],
                    ],
                ],
                'variadic' => [
                    'param' => [
                        'SomeOrg\Module2\Something\ClassOne::methodTwo(($variadicParam)' => [
                            'name' => 'variadicParam',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module2/src/Something/ClassOne.php',
                            'function' => null,
                            'method' => 'methodTwo',
                            'class' => 'SomeOrg\Module2\Something\ClassOne',
                            'apiType' => 'parameter',
                            'isNow' => false,
                        ],
                    ],
                ],
                'default' => [
                    'config' => [
                        'SomeOrg\Module2\Something\DataObjectOne->config1' => [
                            'name' => 'config1',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module2/src/Something/DataObjectOne.php',
                            'class' => 'SomeOrg\Module2\Something\DataObjectOne',
                            'apiType' => 'config',
                            'from' => "'one'",
                            'to' => '1',
                        ],
                        'SomeOrg\Module2\Something\DataObjectOne->config4' => [
                            'name' => 'config4',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module2/src/Something/DataObjectOne.php',
                            'class' => 'SomeOrg\Module2\Something\DataObjectOne',
                            'apiType' => 'config',
                            'from' => 'null',
                            'to' => '4',
                        ],
                    ],
                    'param' => [
                        'SomeOrg\Module2\Something\ClassTwo::someMethod(($returnMe)' => [
                            'name' => 'returnMe',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module2/src/Something/ClassTwo.php',
                            'function' => null,
                            'method' => 'someMethod',
                            'class' => 'SomeOrg\Module2\Something\ClassTwo',
                            'apiType' => 'parameter',
                            'from' => '[]',
                            'to' => null,
                        ],
                    ],
                ],
                'abstract' => [
                    'class' => [
                        'SomeOrg\Module2\Something\ClassTwo' => [
                            'name' => 'SomeOrg\Module2\Something\ClassTwo',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module2/src/Something/ClassTwo.php',
                            'apiType' => 'class',
                        ],
                    ],
                    'method' => [
                        'SomeOrg\Module2\Something\ClassTwo::someMethod()' => [
                            'name' => 'someMethod',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module2/src/Something/ClassTwo.php',
                            'class' => 'SomeOrg\Module2\Something\ClassTwo',
                            'apiType' => 'method',
                        ],
                    ],
                ],
                'readonly' => [
                    'property' => [
                        'SomeOrg\Module2\Something\ClassOne->property4' => [
                            'name' => 'property4',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module2/src/Something/ClassOne.php',
                            'class' => 'SomeOrg\Module2\Something\ClassOne',
                            'apiType' => 'property',
                            'isNow' => false,
                        ],
                        'SomeOrg\Module2\Something\ClassOne->property5' => [
                            'name' => 'property5',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module2/src/Something/ClassOne.php',
                            'class' => 'SomeOrg\Module2\Something\ClassOne',
                            'apiType' => 'property',
                            'isNow' => true,
                        ],
                    ],
                ],
                'final' => [
                    'class' => [
                        'SomeOrg\Module2\Something\ClassOne' => [
                            'name' => 'SomeOrg\Module2\Something\ClassOne',
                            'file' => __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module2/src/Something/ClassOne.php',
                            'apiType' => 'class',
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Changes for enums, global constants, ancestors, static and write visibility, and attributes and tags.
     */
    private static function getExpectedNewApiChanges(): array
    {
        $from = __DIR__ . '/fixture-code/cloned/from/vendor/some-org/module1/code/';
        $to = __DIR__ . '/fixture-code/cloned/to/vendor/some-org/module1/src/';
        $removedConstant = fn (string $name, string $message) => [
            'name' => $name,
            'file' => $from . 'GlobalConstants.php',
            'class' => null,
            'apiType' => 'constant',
            'message' => $message,
        ];
        $removedCase = fn (string $name, string $message, string $class = 'SomeOrg\Module1\Status', string $file = 'Enums.php') => [
            'name' => $name,
            'file' => $from . $file,
            'class' => $class,
            'apiType' => 'enum case',
            'message' => $message,
        ];
        $modifiers = fn (string $name, array $extra) => [
            'name' => $name,
            'file' => $to . 'PropertyModifiers.php',
            'class' => 'SomeOrg\Module1\PropertyModifiers',
            'apiType' => 'property',
            ...$extra,
        ];
        $changedCase = fn (string $name, string $class, string $valueFrom, string $valueTo) => [
            'name' => $name,
            'file' => $to . 'Enums.php',
            'class' => $class,
            'apiType' => 'enum case',
            'from' => $valueFrom,
            'to' => $valueTo,
        ];
        $removedClassLike = fn (string $name, string $file, string $apiType, string $message) => [
            'name' => $name,
            'file' => $from . $file,
            'apiType' => $apiType,
            'message' => $message,
        ];
        $property = fn (string $name, array $extra) => [
            'name' => $name,
            'file' => $to . 'PropertyChanges.php',
            'class' => 'SomeOrg\Module1\PropertyChanges',
            'apiType' => 'property',
            ...$extra,
        ];
        $lostAncestor = fn (string $name, string $apiType, string $ancestor, bool $losesInterfaces = false) => [
            'name' => $name,
            'file' => $to . 'Hierarchy.php',
            'apiType' => $apiType,
            'ancestor' => $ancestor,
            'losesInterfaces' => $losesInterfaces,
        ];
        return [
            'some-org/module1' => [
                'removed' => [
                    'class' => [
                        'SomeOrg\Module1\RemovedDeprecatedEnum' => $removedClassLike('SomeOrg\Module1\RemovedDeprecatedEnum', 'Enums.php', 'enum', 'Use Status instead'),
                        'SomeOrg\Module1\RemovedEnum' => $removedClassLike('SomeOrg\Module1\RemovedEnum', 'Enums.php', 'enum', ''),
                        'SomeOrg\Module1\HierarchyRemovedBase' => $removedClassLike('SomeOrg\Module1\HierarchyRemovedBase', 'Hierarchy.php', 'class', 'No longer needed'),
                        'SomeOrg\Module1\RemovedImplementer' => $removedClassLike('SomeOrg\Module1\RemovedImplementer', 'Hierarchy.php', 'class', 'Removed with its interface'),
                    ],
                    'case' => [
                        'SomeOrg\Module1\Status::Removed' => $removedCase('Removed', 'Use Status::Draft instead'),
                        'SomeOrg\Module1\Status::Gone' => $removedCase('Gone', ''),
                        'SomeOrg\Module1\CaseChanges::MalformedCase' => $removedCase('MalformedCase', 'Malformed version', 'SomeOrg\Module1\CaseChanges', 'InternalAndMalformed.php'),
                        // Deprecated with the #[\Deprecated] attribute
                        'SomeOrg\Module1\CaseChanges::AttributeCase' => $removedCase('AttributeCase', 'Use Kept instead', 'SomeOrg\Module1\CaseChanges', 'InternalAndMalformed.php'),
                    ],
                    'const' => [
                        'SomeOrg\Module1\REMOVED_CONST' => $removedConstant('SomeOrg\Module1\REMOVED_CONST', 'Use SomeOrg\Module1\KEPT_CONST instead'),
                        'SomeOrg\Module1\REMOVED_UNDEPRECATED_CONST' => $removedConstant('SomeOrg\Module1\REMOVED_UNDEPRECATED_CONST', ''),
                        'REMOVED_DEFINE' => $removedConstant('REMOVED_DEFINE', 'Use KEPT_CONST instead'),
                        'REMOVED_UNDEPRECATED_DEFINE' => $removedConstant('REMOVED_UNDEPRECATED_DEFINE', ''),
                        'SomeOrg\Module1\MALFORMED_CONST' => [
                            'name' => 'SomeOrg\Module1\MALFORMED_CONST',
                            'file' => $from . 'InternalAndMalformed.php',
                            'class' => null,
                            'apiType' => 'constant',
                            'message' => 'Malformed version',
                        ],
                    ],
                    // Deprecated with the #[\Deprecated] attribute instead of a PHPDoc tag
                    'method' => [
                        'SomeOrg\Module1\AttributeDeprecations::oldMethod()' => [
                            'name' => 'oldMethod',
                            'file' => $from . 'AttributeDeprecations.php',
                            'class' => 'SomeOrg\Module1\AttributeDeprecations',
                            'apiType' => 'method',
                            'message' => 'Use newMethod() instead',
                        ],
                    ],
                ],
                'internal' => [
                    'const' => [
                        'SomeOrg\Module1\BECOMES_INTERNAL_CONST' => [
                            'name' => 'SomeOrg\Module1\BECOMES_INTERNAL_CONST',
                            'file' => $from . 'InternalAndMalformed.php',
                            'class' => null,
                            'apiType' => 'constant',
                            'message' => '',
                        ],
                    ],
                    'case' => [
                        'SomeOrg\Module1\CaseChanges::BecomesInternal' => [
                            'name' => 'BecomesInternal',
                            'file' => $from . 'InternalAndMalformed.php',
                            'class' => 'SomeOrg\Module1\CaseChanges',
                            'apiType' => 'enum case',
                            'message' => '',
                        ],
                    ],
                ],
                'type' => [
                    'class' => [
                        // The class that became an interface also lost a parent, but only the type change is reported.
                        'SomeOrg\Module1\ChangesKind' => [
                            'name' => 'SomeOrg\Module1\ChangesKind',
                            'file' => $to . 'HierarchyEdgeCases.php',
                            'apiType' => 'interface',
                            'from' => 'class',
                            'to' => 'interface',
                        ],
                        'SomeOrg\Module1\BecomesEnum' => [
                            'name' => 'SomeOrg\Module1\BecomesEnum',
                            'file' => $to . 'Enums.php',
                            'apiType' => 'enum',
                            'from' => 'class',
                            'to' => 'enum',
                        ],
                    ],
                ],
                'backingType' => [
                    'class' => [
                        'SomeOrg\Module1\Level' => [
                            'name' => 'SomeOrg\Module1\Level',
                            'file' => $to . 'Enums.php',
                            'apiType' => 'enum',
                            'from' => 'int',
                            'to' => 'string',
                        ],
                    ],
                ],
                'value' => [
                    'case' => [
                        'SomeOrg\Module1\Status::Changed' => $changedCase('Changed', 'SomeOrg\Module1\Status', "'changed'", "'modified'"),
                        'SomeOrg\Module1\Level::Low' => $changedCase('Low', 'SomeOrg\Module1\Level', '1', "'low'"),
                    ],
                ],
                // Each loss is reported once, on the class-like that dropped the direct parent or interface.
                // Class-likes that inherit from it, and ancestors of the dropped parent or interface, are not reported.
                'extends' => [
                    'class' => [
                        'SomeOrg\Module1\SwitchedParent:SomeOrg\Module1\KeepsInterfaceParent' => $lostAncestor('SomeOrg\Module1\SwitchedParent', 'class', 'SomeOrg\Module1\KeepsInterfaceParent', true),
                        'SomeOrg\Module1\DropsParent:SomeOrg\Module1\HierarchyBase' => $lostAncestor('SomeOrg\Module1\DropsParent', 'class', 'SomeOrg\Module1\HierarchyBase'),
                        // The class-like still declares the interface of its old parent, so no interfaces are lost with the parent.
                        'SomeOrg\Module1\KeepsInterfaceDirectly:SomeOrg\Module1\KeepsInterfaceParent' => $lostAncestor('SomeOrg\Module1\KeepsInterfaceDirectly', 'class', 'SomeOrg\Module1\KeepsInterfaceParent'),
                    ],
                ],
                // Not reported: ancestors that were internal, changes to traits, and ancestors that only differ in letter case.
                // An internal parent's own changes are not reported, so an interface lost through it is reported on the child.
                'implements' => [
                    'class' => [
                        'SomeOrg\Module1\UnderInternal:SomeOrg\Module1\DeepInterface' => [
                            'name' => 'SomeOrg\Module1\UnderInternal',
                            'file' => $to . 'HierarchyEdgeCases.php',
                            'apiType' => 'class',
                            'ancestor' => 'SomeOrg\Module1\DeepInterface',
                            'losesInterfaces' => false,
                        ],
                        'SomeOrg\Module1\EnumLosesInterface:SomeOrg\Module1\EnumInterface' => [
                            'name' => 'SomeOrg\Module1\EnumLosesInterface',
                            'file' => $to . 'HierarchyEdgeCases.php',
                            'apiType' => 'enum',
                            'ancestor' => 'SomeOrg\Module1\EnumInterface',
                            'losesInterfaces' => false,
                        ],
                        'SomeOrg\Module1\LosesInterface:SomeOrg\Module1\LostInterface' => $lostAncestor('SomeOrg\Module1\LosesInterface', 'class', 'SomeOrg\Module1\LostInterface'),
                        'SomeOrg\Module1\DropsChildInterface:SomeOrg\Module1\KeptChildInterface' => $lostAncestor('SomeOrg\Module1\DropsChildInterface', 'class', 'SomeOrg\Module1\KeptChildInterface', true),
                        'SomeOrg\Module1\DropsInterfaces:Countable' => $lostAncestor('SomeOrg\Module1\DropsInterfaces', 'class', 'Countable'),
                        'SomeOrg\Module1\HierarchyChildInterface:SomeOrg\Module1\HierarchyInterface' => $lostAncestor('SomeOrg\Module1\HierarchyChildInterface', 'interface', 'SomeOrg\Module1\HierarchyInterface'),
                    ],
                ],
                // Nothing is reported for the config property that stopped being static. Only its visibility changed.
                'static' => [
                    'property' => [
                        'SomeOrg\Module1\PropertyChanges->becomesStatic' => $property('becomesStatic', ['isNow' => true]),
                        'SomeOrg\Module1\PropertyChanges->becomesNonStatic' => $property('becomesNonStatic', ['isNow' => false]),
                    ],
                ],
                'final' => [
                    'property' => [
                        'SomeOrg\Module1\PropertyModifiers->becomesFinal' => $modifiers('becomesFinal', []),
                    ],
                ],
                'visibility' => [
                    'property' => [
                        // Protected to private. A property without asymmetric visibility has no write visibility change.
                        'SomeOrg\Module1\PropertyModifiers->becomesPrivate' => $modifiers('becomesPrivate', ['from' => 'protected', 'to' => 'private']),
                    ],
                    'config' => [
                        'SomeOrg\Module1\PropertyChanges->configLosesStatic' => $property('configLosesStatic', ['from' => 'private', 'to' => 'protected']),
                    ],
                ],
                'writeVisibility' => [
                    'property' => [
                        'SomeOrg\Module1\PropertyModifiers->becomesSymmetric' => $modifiers('becomesSymmetric', ['from' => 'private', 'to' => 'public']),
                        'SomeOrg\Module1\PropertyChanges->gainsPrivateSet' => $property('gainsPrivateSet', ['from' => 'public', 'to' => 'private']),
                        // readOnlyGainsProtectedSet is not reported. A public readonly property is already protected(set).
                        'SomeOrg\Module1\PropertyModifiers->readOnlyGainsPrivateSet' => $modifiers('readOnlyGainsPrivateSet', ['from' => 'protected', 'to' => 'private']),
                        // Properties of a readonly class are readonly too
                        'SomeOrg\Module1\ReadOnlyClassProperties->gainsPrivateSet' => [
                            'name' => 'gainsPrivateSet',
                            'file' => $to . 'PropertyModifiers.php',
                            'class' => 'SomeOrg\Module1\ReadOnlyClassProperties',
                            'apiType' => 'property',
                            'from' => 'protected',
                            'to' => 'private',
                        ],
                    ],
                ],
                // The @readonly tag was removed. Going from readonly to private(set) is reported as a read-only change only.
                'readonly' => [
                    'property' => [
                        'SomeOrg\Module1\PropertyModifiers->readOnlyToPrivateSet' => $modifiers('readOnlyToPrivateSet', ['isNow' => false]),
                        'SomeOrg\Module1\PropertyChanges->losesReadOnlyTag' => $property('losesReadOnlyTag', ['isNow' => false]),
                    ],
                ],
            ],
            // Code anywhere in app/ is reported under one pseudo-module
            'app/ dir (from one of the recipes)' => [
                'removed' => [
                    'const' => [
                        'APP_REMOVED_CONST' => [
                            'name' => 'APP_REMOVED_CONST',
                            'file' => __DIR__ . '/fixture-code/cloned/from/app/_config.php',
                            'class' => null,
                            'apiType' => 'constant',
                            'message' => 'Use something else instead',
                        ],
                    ],
                ],
            ],
        ];
    }
}
