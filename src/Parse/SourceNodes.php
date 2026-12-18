<?php

namespace SilverStripe\DeprecationChecker\Parse;

use LogicException;
use phpDocumentor\Reflection\Metadata\Metadata;
use phpDocumentor\Reflection\Metadata\MetaDataContainer;
use phpDocumentor\Reflection\Php\Factory\ClassConstantIterator;
use phpDocumentor\Reflection\Php\Factory\ContextStack;
use phpDocumentor\Reflection\Php\Factory\Reducer\Reducer;
use phpDocumentor\Reflection\Php\Property as PropertyElement;
use phpDocumentor\Reflection\Php\StrategyContainer;
use PhpParser\Modifiers;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\Property;

/**
 * Keeps the php-parser nodes for native types and default values.
 *
 * Reflection gives Mixed_ for both "no type" and "mixed", and gives defaults only as printed strings.
 * The comparer needs to know if a type is declared, and needs the default value AST to compare config arrays.
 */
class SourceNodes implements Metadata, Reducer
{
    public function __construct(
        /** Return type of a method or function */
        public readonly ?Node $returnType = null,
        /** @var array<string, array{type: ?Node, default: ?Expr}> keyed by parameter name */
        public readonly array $params = [],
        /** Type of a property or class constant */
        public readonly ?Node $type = null,
        /** Default value of a property */
        public readonly ?Expr $default = null,
        /** Whether a property is declared final */
        public readonly bool $final = false,
    ) {
    }

    public function key(): string
    {
        return 'source-nodes';
    }

    public function reduce(ContextStack $context, object $data, StrategyContainer $strategies, ?object $carry): ?object
    {
        if (!$carry instanceof MetaDataContainer) {
            return $carry;
        }
        if ($data instanceof FunctionLike) {
            // Methods and functions
            $params = [];
            foreach ($data->getParams() as $param) {
                $params[(string) $param->var->name] = ['type' => $param->type, 'default' => $param->default];
            }
            $carry->addMetadata(new SourceNodes($data->getReturnType(), $params));
        } elseif ($data instanceof Property && $carry instanceof PropertyElement) {
            // Properties. One statement can declare more than one property, so find the one for this element.
            foreach ($data->props as $prop) {
                if ($prop->name->toString() === $carry->getName()) {
                    $carry->addMetadata(new SourceNodes(type: $data->type, default: $prop->default, final: (bool) ($data->flags & Modifiers::FINAL)));
                }
            }
        } elseif ($data instanceof Param) {
            // Promoted constructor parameters. The parameter default is not a default for the property.
            $carry->addMetadata(new SourceNodes(type: $data->type, final: (bool) ($data->flags & Modifiers::FINAL)));
        } elseif ($data instanceof ClassConstantIterator) {
            $carry->addMetadata(new SourceNodes(type: $data->getType()));
        }
        return $carry;
    }

    /**
     * Get the nodes recorded for an element.
     */
    public static function for(MetaDataContainer $element): SourceNodes
    {
        $nodes = $element->getMetadata()['source-nodes'] ?? null;
        if (!$nodes instanceof SourceNodes) {
            throw new LogicException('No source nodes for ' . get_class($element) . '. Check ProjectFactoryBuilder.');
        }
        return $nodes;
    }
}
