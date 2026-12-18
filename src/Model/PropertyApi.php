<?php

namespace SilverStripe\DeprecationChecker\Model;

use phpDocumentor\Reflection\Php\AsymmetricVisibility;
use phpDocumentor\Reflection\Php\Property;
use PhpParser\Node\Expr;
use SilverStripe\DeprecationChecker\Parse\SourceNodes;

class PropertyApi extends AbstractMemberApi
{
    public function __construct(private readonly Property $property, ClassLikeApi $class, private readonly SourceNodes $nodes)
    {
        parent::__construct($property->getDocBlock(), $class, $property->getAttributes());
    }

    public function getName(): string
    {
        return $this->property->getName();
    }

    public function getVisibility(): string
    {
        return (string) ($this->property->getVisibility() ?? 'public');
    }

    public function isStatic(): bool
    {
        return $this->property->isStatic();
    }

    public function isFinal(): bool
    {
        return $this->nodes->final;
    }

    public function isReadOnly(): bool
    {
        return $this->property->isReadOnly() || $this->hasTag('readonly');
    }

    /**
     * Get the write visibility of a property with asymmetric visibility. Empty string for other properties.
     */
    public function getWriteVisibility(): string
    {
        $visibility = $this->property->getVisibility();
        return $visibility instanceof AsymmetricVisibility ? (string) $visibility->getWriteVisibility() : '';
    }

    /**
     * Get the visibility that applies when writing to the property.
     * A public native readonly property without asymmetric visibility is implicitly protected(set).
     * All properties of a native readonly class are native readonly.
     */
    public function getEffectiveWriteVisibility(): string
    {
        $writeVisibility = $this->getWriteVisibility();
        if ($writeVisibility !== '') {
            return $writeVisibility;
        }
        $visibility = $this->getVisibility();
        if ($visibility === 'public' && $this->isNativeReadOnly()) {
            return 'protected';
        }
        return $visibility;
    }

    private function isNativeReadOnly(): bool
    {
        return $this->property->isReadOnly() || $this->getClass()->isNativeReadOnly();
    }

    public function getType(): string
    {
        return TypeFormatter::format($this->nodes->type);
    }

    /**
     * Get the default value as a php-parser node. Promoted constructor parameters have none.
     */
    public function getDefaultNode(): ?Expr
    {
        return $this->nodes->default;
    }
}
