<?php

namespace SilverStripe\DeprecationChecker\Model;

use phpDocumentor\Reflection\Php\Method;
use SilverStripe\DeprecationChecker\Parse\SourceNodes;

class MethodApi extends AbstractMemberApi
{
    /** @var array<string, ParameterApi>|null */
    private ?array $parameters = null;

    public function __construct(private readonly Method $method, ClassLikeApi $class, private readonly SourceNodes $nodes)
    {
        parent::__construct($method->getDocBlock(), $class, $method->getAttributes());
    }

    public function getName(): string
    {
        return $this->method->getName();
    }

    public function getVisibility(): string
    {
        return (string) ($this->method->getVisibility() ?? 'public');
    }

    public function isFinal(): bool
    {
        return $this->method->isFinal();
    }

    public function isAbstract(): bool
    {
        return $this->method->isAbstract();
    }

    public function isStatic(): bool
    {
        return $this->method->isStatic();
    }

    public function isByRef(): bool
    {
        return $this->method->getHasReturnByReference();
    }

    public function getType(): string
    {
        return TypeFormatter::format($this->nodes->returnType);
    }

    /**
     * Get the parameters in declaration order, keyed by name.
     *
     * @return array<string, ParameterApi>
     */
    public function getParameters(): array
    {
        $this->parameters ??= ParameterApi::forOwner($this, $this->method->getArguments(), $this->nodes);
        return $this->parameters;
    }

    public function __clone(): void
    {
        // Parameters belong to the method they were built for.
        $this->parameters = null;
    }
}
