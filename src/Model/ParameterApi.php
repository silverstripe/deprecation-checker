<?php

namespace SilverStripe\DeprecationChecker\Model;

use LogicException;
use phpDocumentor\Reflection\Php\Argument;
use PhpParser\Node;
use SilverStripe\DeprecationChecker\Compare\DefaultValues;
use SilverStripe\DeprecationChecker\Parse\SourceNodes;

class ParameterApi extends AbstractApi
{
    public function __construct(
        private readonly MethodApi|FunctionApi $owner,
        private readonly Argument $argument,
        private readonly ?Node $typeNode,
        private readonly ?Node $defaultNode,
    ) {
        parent::__construct(null);
    }

    /**
     * Build the parameters of a method or function, keyed by name.
     *
     * @param Argument[] $arguments
     * @return array<string, ParameterApi>
     */
    public static function forOwner(MethodApi|FunctionApi $owner, array $arguments, SourceNodes $nodes): array
    {
        $parameters = [];
        foreach ($arguments as $argument) {
            $paramNodes = $nodes->params[$argument->getName()] ?? null;
            if ($paramNodes === null) {
                throw new LogicException("No source nodes for parameter \${$argument->getName()} of {$owner->getName()}()");
            }
            $parameters[$argument->getName()] = new ParameterApi($owner, $argument, $paramNodes['type'], $paramNodes['default']);
        }
        return $parameters;
    }

    public function getName(): string
    {
        return $this->argument->getName();
    }

    public function getMethod(): ?MethodApi
    {
        return $this->owner instanceof MethodApi ? $this->owner : null;
    }

    public function getFunction(): ?FunctionApi
    {
        return $this->owner instanceof FunctionApi ? $this->owner : null;
    }

    /**
     * Get the class-like of the method this parameter belongs to, if there is one.
     */
    public function getClass(): ?ClassLikeApi
    {
        return $this->getMethod()?->getClass();
    }

    public function getFile(): ?string
    {
        return $this->owner->getFile();
    }

    public function getType(): string
    {
        return TypeFormatter::format($this->typeNode);
    }

    /**
     * Get the default value as source code, with fully qualified names.
     */
    public function getDefault(): ?string
    {
        return DefaultValues::forParam($this->defaultNode);
    }

    public function isVariadic(): bool
    {
        return $this->argument->isVariadic();
    }

    public function isByRef(): bool
    {
        return $this->argument->isByReference();
    }
}
