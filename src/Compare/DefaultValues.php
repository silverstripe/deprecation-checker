<?php

namespace SilverStripe\DeprecationChecker\Compare;

use LogicException;
use PhpParser\Node;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\UnaryMinus;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\Float_;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\MagicConst\Class_;
use PhpParser\Node\Scalar\String_;
use PhpParser\PrettyPrinter\Standard;

/**
 * Turns default value nodes from SourceNodes into the values BreakingChangesComparer compares.
 */
class DefaultValues
{
    /**
     * Get the default value of a parameter as source code.
     * Fully qualified names have no leading backslash, the same as in types.
     */
    public static function forParam(?Node $default): ?string
    {
        if ($default === null) {
            return null;
        }
        // NameResolver adds a leading backslash to constants like null, but only in files without a namespace.
        // Remove the backslash so the output is the same in both cases.
        $printer = new class extends Standard {
            protected function pName_FullyQualified(FullyQualified $node): string
            {
                return $node->toString();
            }
        };
        return $printer->prettyPrintExpr($default);
    }

    /**
     * Get the default value of a property as a string, or an array for array values.
     */
    public static function forProperty(?Node $node, string $className): string|array
    {
        if (!$node) {
            return 'null';
        }
        if ($node instanceof String_) {
            return "'{$node->value}'";
        }
        if ($node instanceof Array_) {
            $items = [];
            foreach ($node->items as $item) {
                $key = trim(DefaultValues::forProperty($item->key, $className), "'");
                $items[$key] = DefaultValues::forProperty($item->value, $className);
            }
            return $items;
        }
        // ConstFetch includes null and bool values
        if ($node instanceof ConstFetch) {
            return $node->name->toString();
        }
        if ($node instanceof ClassConstFetch) {
            $class = $node->class->toString();
            $const = $node->name->toString();
            if ($const === 'class') {
                return $class;
            }
            return "{$class}::{$const}";
        }
        if ($node instanceof Int_ || $node instanceof Float_) {
            return (string) $node->value;
        }
        if ($node instanceof Concat) {
            $left = trim(DefaultValues::forProperty($node->left, $className), "'");
            $right = trim(DefaultValues::forProperty($node->right, $className), "'");
            return "'{$left}{$right}'";
        }
        if ($node instanceof UnaryMinus && ($node->expr instanceof Int_ || $node->expr instanceof Float_)) {
            return '-' . DefaultValues::forProperty($node->expr, $className);
        }
        if ($node instanceof Class_) {
            return $className;
        }
        $nodeClass = get_class($node);
        throw new LogicException("Unexpected node type {$nodeClass} - need to add logic to handle this.");
    }

    /**
     * Get the extension class names from the default value of an $extensions property.
     * Items that aren't SomeClass::class are returned as null.
     *
     * @return array<string|null>
     */
    public static function extensionClasses(?Node $node): array
    {
        if (!$node instanceof Array_) {
            return [];
        }
        $classes = [];
        foreach ($node->items as $item) {
            $value = $item->value;
            $classes[] = $value instanceof ClassConstFetch ? $value->class->toString() : null;
        }
        return $classes;
    }
}
