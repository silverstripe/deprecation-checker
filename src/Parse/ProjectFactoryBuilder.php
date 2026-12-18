<?php

namespace SilverStripe\DeprecationChecker\Parse;

use phpDocumentor\Reflection\DocBlockFactory;
use phpDocumentor\Reflection\Php\Expression\ExpressionPrinter;
use phpDocumentor\Reflection\Php\Factory;
use phpDocumentor\Reflection\Php\Factory\Reducer\Attribute;
use phpDocumentor\Reflection\Php\Factory\Reducer\Parameter;
use phpDocumentor\Reflection\Php\NodesFactory;
use phpDocumentor\Reflection\Php\ProjectFactory;
use phpDocumentor\Reflection\Php\ProjectFactoryStrategies;

/**
 * Copied from ProjectFactory::createInstance() in phpdocumentor/reflection 7.0.0. The only change is the SourceNodes reducer.
 * Reducers can only be given to strategies when they are made, so addStrategy() can't be used for this.
 */
class ProjectFactoryBuilder
{
    public static function create(): ProjectFactory
    {
        $docblockFactory = DocBlockFactory::createInstance();
        $expressionPrinter = new ExpressionPrinter();
        $attributeReducer = new Attribute();
        $parameterReducer = new Parameter($expressionPrinter);
        $sourceNodes = new SourceNodes();
        $functionReducers = [$attributeReducer, $parameterReducer, $sourceNodes];

        $methodStrategy = new Factory\Method($docblockFactory, $functionReducers);
        $strategies = new ProjectFactoryStrategies([
            new Factory\Namespace_(),
            new Factory\Class_($docblockFactory, [$attributeReducer]),
            new Factory\Enum_($docblockFactory, [$attributeReducer]),
            new Factory\EnumCase($docblockFactory, $expressionPrinter, [$attributeReducer]),
            new Factory\Define($docblockFactory, $expressionPrinter),
            new Factory\GlobalConstant($docblockFactory, $expressionPrinter),
            new Factory\ClassConstant($docblockFactory, $expressionPrinter, [$attributeReducer, $sourceNodes]),
            new Factory\File($docblockFactory, NodesFactory::createInstance()),
            new Factory\Function_($docblockFactory, $functionReducers),
            new Factory\Interface_($docblockFactory, [$attributeReducer]),
            $methodStrategy,
            new Factory\Property($docblockFactory, $expressionPrinter, [$attributeReducer, $parameterReducer, $sourceNodes]),
            new Factory\Trait_($docblockFactory, [$attributeReducer]),
            new Factory\IfStatement(),
            new Factory\TraitUse(),
        ]);
        $strategies->addStrategy(
            new Factory\ConstructorPromotion($methodStrategy, $docblockFactory, $expressionPrinter, $functionReducers),
            1100,
        );
        $strategies->addStrategy(new Factory\Noop(), -PHP_INT_MAX);
        return new ProjectFactory($strategies);
    }
}
