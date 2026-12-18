<?php

namespace SilverStripe\DeprecationChecker\Model;

use phpDocumentor\Reflection\Php\EnumCase;

class EnumCaseApi extends AbstractMemberApi
{
    public function __construct(private readonly EnumCase $case, ClassLikeApi $class)
    {
        parent::__construct($case->getDocBlock(), $class, $case->getAttributes());
    }

    public function getName(): string
    {
        return $this->case->getName();
    }

    /**
     * Get the backing value as source code, for example `'draft'` or `1`. Null for a case of a pure enum.
     */
    public function getValue(): ?string
    {
        return $this->case->getValue()?->render();
    }

    /**
     * Get the backing value as a PHP value, so `'a'` and `"a"` are the same. Falls back to source code
     * for values that can't be evaluated. Null for a case of a pure enum.
     */
    public function getEvaluatedValue(): mixed
    {
        $source = $this->getValue();
        return $source === null ? null : self::evaluateSource($source);
    }
}
