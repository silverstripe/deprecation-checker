<?php

namespace SilverStripe\DeprecationChecker\Model;

use phpDocumentor\Reflection\Php\Constant;

/**
 * A constant declared with `const` or `define()` outside of a class-like.
 */
class GlobalConstantApi extends AbstractApi
{
    public function __construct(private readonly Constant $constant, private readonly ?string $file)
    {
        parent::__construct($constant->getDocBlock(), $constant->getAttributes());
    }

    public function getName(): string
    {
        return ltrim((string) $this->constant->getFqsen(), '\\');
    }

    public function getFile(): ?string
    {
        return $this->file;
    }
}
