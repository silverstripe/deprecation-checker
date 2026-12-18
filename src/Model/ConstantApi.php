<?php

namespace SilverStripe\DeprecationChecker\Model;

use phpDocumentor\Reflection\Php\Constant;
use SilverStripe\DeprecationChecker\Parse\SourceNodes;

class ConstantApi extends AbstractMemberApi
{
    public function __construct(private readonly Constant $constant, ClassLikeApi $class, private readonly SourceNodes $nodes)
    {
        parent::__construct($constant->getDocBlock(), $class, $constant->getAttributes());
    }

    public function getName(): string
    {
        return $this->constant->getName();
    }

    public function getVisibility(): string
    {
        return (string) $this->constant->getVisibility();
    }

    public function isFinal(): bool
    {
        return $this->constant->isFinal();
    }

    public function getType(): string
    {
        return TypeFormatter::format($this->nodes->type);
    }
}
