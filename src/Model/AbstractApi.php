<?php

namespace SilverStripe\DeprecationChecker\Model;

use phpDocumentor\Reflection\DocBlock;
use phpDocumentor\Reflection\Php\Attribute;
use PhpParser\ConstExprEvaluationException;
use PhpParser\ConstExprEvaluator;
use PhpParser\Error;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Parser;
use PhpParser\ParserFactory;

/**
 * Shared behaviour for API classes. Reads docblock tags and attributes, and provides "not applicable" defaults.
 */
abstract class AbstractApi implements Api
{
    private static ?Parser $parser = null;

    /**
     * @param Attribute[] $attributes
     */
    public function __construct(private readonly ?DocBlock $docBlock, private readonly array $attributes = [])
    {
    }

    public function isInternal(): bool
    {
        return $this->hasTag('internal');
    }

    public function isDeprecated(): bool
    {
        return $this->hasTag('deprecated') || $this->getDeprecatedAttribute() !== null;
    }

    public function getDeprecationNotices(): array
    {
        $notices = [];
        foreach ($this->docBlock?->getTagsByName('deprecated') ?? [] as $tag) {
            // Cast the tag instead of reading its version, so malformed versions stay visible.
            $notices[] = trim(preg_replace('/\s+/', ' ', (string) $tag));
        }
        $attribute = $this->getDeprecatedAttribute();
        if ($notices === [] && $attribute !== null) {
            return $this->getAttributeNotices($attribute);
        }
        return $notices;
    }

    public function getVisibility(): string
    {
        return '';
    }

    protected function hasTag(string $name): bool
    {
        return $this->docBlock?->hasTag($name) ?? false;
    }

    private function getDeprecatedAttribute(): ?Attribute
    {
        foreach ($this->attributes as $attribute) {
            if (strtolower(ltrim((string) $attribute->getFqsen(), '\\')) === 'deprecated') {
                return $attribute;
            }
        }
        return null;
    }

    /**
     * Build a notice from the "since" and "message" arguments of the Deprecated attribute.
     *
     * @return list<string>
     */
    private function getAttributeNotices(Attribute $attribute): array
    {
        $arguments = $attribute->getArguments();
        if ($arguments === []) {
            return [];
        }
        $positional = [];
        $named = [];
        foreach ($arguments as $argument) {
            if ($argument->getName() === null) {
                $positional[] = $argument->getValue();
            } else {
                $named[$argument->getName()] = $argument->getValue();
            }
        }
        $message = $named['message'] ?? $positional[0] ?? null;
        $since = $named['since'] ?? $positional[1] ?? null;
        $parts = [];
        foreach ([$since, $message] as $part) {
            if ($part !== null) {
                $parts[] = $this->evaluateAttributeArgument($part);
            }
        }
        return [trim(implode(' ', $parts))];
    }

    /**
     * Get the value of a constant expression written as source code, for example `'a'` or `0x1`.
     * Expressions that can't be evaluated come back as source text.
     */
    protected static function evaluateSource(string $source): mixed
    {
        try {
            self::$parser ??= (new ParserFactory())->createForHostVersion();
            $expression = self::$parser->parse('<?php ' . $source . ';')[0] ?? null;
            if (!$expression instanceof Expression) {
                return $source;
            }
            return (new ConstExprEvaluator())->evaluateSilently($expression->expr);
        } catch (ConstExprEvaluationException | Error) {
            return $source;
        }
    }

    /**
     * Get the value of a string literal. Other source code is returned as it is.
     */
    private function evaluateAttributeArgument(string $source): string
    {
        $value = self::evaluateSource($source);
        return is_string($value) ? $value : $source;
    }

    public function isFinal(): bool
    {
        return false;
    }

    public function isAbstract(): bool
    {
        return false;
    }

    public function isStatic(): bool
    {
        return false;
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function isByRef(): bool
    {
        return false;
    }

    public function getType(): string
    {
        return '';
    }

    public function getExtensionClass(): ?ClassLikeApi
    {
        return null;
    }
}
