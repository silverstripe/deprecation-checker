<?php

namespace SilverStripe\DeprecationChecker\Model;

use phpDocumentor\Reflection\DocBlock;
use phpDocumentor\Reflection\Php\Attribute;

/**
 * Shared behaviour for methods, properties, and constants, which belong to a class-like.
 */
abstract class AbstractMemberApi extends AbstractApi
{
    private ?ClassLikeApi $extensionClass = null;

    /**
     * @param Attribute[] $attributes
     */
    public function __construct(?DocBlock $docBlock, private ClassLikeApi $class, array $attributes = [])
    {
        parent::__construct($docBlock, $attributes);
    }

    /**
     * Get the class-like that declares this member. For trait members this is the trait.
     * For members copied from an extension this is the class the extension is applied to.
     */
    public function getClass(): ClassLikeApi
    {
        return $this->class;
    }

    public function getFile(): ?string
    {
        return $this->class->getFile();
    }

    public function getExtensionClass(): ?ClassLikeApi
    {
        return $this->extensionClass;
    }

    /**
     * Get a copy of this member for the class that the extension is applied to.
     * The copy is marked as coming from the extension.
     */
    public function forExtension(ClassLikeApi $target, ClassLikeApi $extension): static
    {
        $copy = clone $this;
        $copy->class = $target;
        $copy->extensionClass = $extension;
        return $copy;
    }
}
