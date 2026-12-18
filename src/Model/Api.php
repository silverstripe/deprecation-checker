<?php

namespace SilverStripe\DeprecationChecker\Model;

/**
 * Read-only description of a piece of API: a class-like, function, method, property, constant, or parameter.
 */
interface Api
{
    /**
     * Short name for members and parameters. Fully qualified name, without a leading backslash, for class-likes and functions.
     */
    public function getName(): string;

    /**
     * The file the API is declared in. For members, the file of the class-like that declares them.
     */
    public function getFile(): ?string;

    public function isInternal(): bool;

    public function isDeprecated(): bool;

    /**
     * One string for each @deprecated tag, as written (version and message) with whitespace collapsed.
     *
     * @return list<string>
     */
    public function getDeprecationNotices(): array;

    /**
     * One of "public", "protected", or "private". Empty string if not applicable.
     */
    public function getVisibility(): string;

    public function isFinal(): bool;

    public function isAbstract(): bool;

    public function isStatic(): bool;

    public function isReadOnly(): bool;

    public function isByRef(): bool;

    /**
     * Return type for methods and functions, declared type for properties, constants, and parameters.
     * Empty string if there is no declared type.
     */
    public function getType(): string;

    /**
     * The extension class this API was copied from. Null unless it is a method or property added from an extension.
     */
    public function getExtensionClass(): ?ClassLikeApi;
}
