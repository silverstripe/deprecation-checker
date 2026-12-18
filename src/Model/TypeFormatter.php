<?php

namespace SilverStripe\DeprecationChecker\Model;

use LogicException;
use PhpParser\Node;
use PhpParser\Node\Identifier;
use PhpParser\Node\IntersectionType;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\UnionType;

/**
 * Turns php-parser type nodes into type strings.
 *
 * Unions use "|", intersections use "&", and intersections inside unions are wrapped in parentheses.
 * "?T" is written as "T|null". Class names are expected to be resolved already, and have no leading backslash.
 */
class TypeFormatter
{
    /**
     * Get the type as a string. Returns an empty string if there is no declared type.
     */
    public static function format(?Node $type): string
    {
        if ($type === null) {
            return '';
        }
        if ($type instanceof Identifier || $type instanceof Name) {
            return $type->toString();
        }
        if ($type instanceof NullableType) {
            return TypeFormatter::format($type->type) . '|null';
        }
        if ($type instanceof UnionType) {
            return TypeFormatter::formatParts($type->types, '|', true);
        }
        if ($type instanceof IntersectionType) {
            return TypeFormatter::formatParts($type->types, '&', false);
        }
        throw new LogicException('Unexpected type node ' . get_class($type) . ' - need to add logic to handle this.');
    }

    /**
     * @param Node[] $types
     */
    private static function formatParts(array $types, string $separator, bool $wrapIntersections): string
    {
        $parts = [];
        foreach ($types as $type) {
            $part = TypeFormatter::format($type);
            if ($wrapIntersections && $type instanceof IntersectionType) {
                $part = "($part)";
            }
            $parts[] = $part;
        }
        return implode($separator, $parts);
    }
}
