<?php

namespace SilverStripe\DeprecationChecker\Parse;

/**
 * Something that went wrong while looking for or parsing code.
 */
class ParseProblem
{
    public function __construct(
        private readonly string $message,
        private readonly ?string $file = null,
        private readonly ?int $line = null,
    ) {
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getFile(): ?string
    {
        return $this->file;
    }

    public function getLine(): ?int
    {
        return $this->line;
    }
}
