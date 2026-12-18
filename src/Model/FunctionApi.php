<?php

namespace SilverStripe\DeprecationChecker\Model;

use phpDocumentor\Reflection\Php\Function_;
use SilverStripe\DeprecationChecker\Parse\SourceNodes;

/**
 * A function in the global or a namespaced scope, not a method.
 */
class FunctionApi extends AbstractApi
{
    /** @var array<string, ParameterApi>|null */
    private ?array $parameters = null;

    private readonly SourceNodes $nodes;

    public function __construct(private readonly Function_ $function, private readonly ?string $file)
    {
        parent::__construct($function->getDocBlock(), $function->getAttributes());
        $this->nodes = SourceNodes::for($function);
    }

    public function getName(): string
    {
        // The Fqsen of a function ends with "()".
        return substr(ltrim((string) $this->function->getFqsen(), '\\'), 0, -2);
    }

    public function getFile(): ?string
    {
        return $this->file;
    }

    public function isByRef(): bool
    {
        return $this->function->getHasReturnByReference();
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
        $this->parameters ??= ParameterApi::forOwner($this, $this->function->getArguments(), $this->nodes);
        return $this->parameters;
    }
}
