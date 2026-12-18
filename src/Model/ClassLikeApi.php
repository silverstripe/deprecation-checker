<?php

namespace SilverStripe\DeprecationChecker\Model;

use phpDocumentor\Reflection\Php\Class_;
use phpDocumentor\Reflection\Php\Enum_;
use phpDocumentor\Reflection\Php\Interface_;
use phpDocumentor\Reflection\Php\Trait_;
use SilverStripe\DeprecationChecker\Parse\CodeBase;
use SilverStripe\DeprecationChecker\Parse\SourceNodes;

/**
 * A class, interface, trait, or enum.
 *
 * Deep member lists follow PHP precedence, from highest to lowest:
 * - the class-like's own members
 * - members from its traits
 * - members from its parent class, which already includes the parent's traits
 *
 * Interfaces get the members of the interfaces they extend, last.
 * Constants and properties from interfaces are not included, so that the output stays the same as earlier versions.
 * Private methods and private non-static properties are left out.
 */
class ClassLikeApi extends AbstractApi
{
    public const KIND_CLASS = 'class';

    public const KIND_INTERFACE = 'interface';

    public const KIND_TRAIT = 'trait';

    public const KIND_ENUM = 'enum';

    /** @var array<string, MethodApi>|null Keyed by lowercase name */
    private ?array $declaredMethods = null;

    /** @var array<string, PropertyApi>|null */
    private ?array $declaredProperties = null;

    /** @var array<string, ConstantApi>|null */
    private ?array $declaredConstants = null;

    /** @var array<string, EnumCaseApi>|null */
    private ?array $cases = null;

    /** @var array<string, MethodApi> Keyed by lowercase name */
    private array $extensionMethods = [];

    /** @var array<string, PropertyApi> */
    private array $extensionProperties = [];

    public function __construct(
        private readonly CodeBase $codeBase,
        private readonly Class_|Interface_|Trait_|Enum_ $element,
        private readonly ?string $file,
    ) {
        parent::__construct($element->getDocBlock(), $element->getAttributes());
    }

    public function getCodeBase(): CodeBase
    {
        return $this->codeBase;
    }

    public function getName(): string
    {
        return ltrim((string) $this->element->getFqsen(), '\\');
    }

    public function getFile(): ?string
    {
        return $this->file;
    }

    /**
     * One of the KIND_* constants.
     */
    public function getKind(): string
    {
        return match (true) {
            $this->element instanceof Interface_ => ClassLikeApi::KIND_INTERFACE,
            $this->element instanceof Trait_ => ClassLikeApi::KIND_TRAIT,
            $this->element instanceof Enum_ => ClassLikeApi::KIND_ENUM,
            default => ClassLikeApi::KIND_CLASS,
        };
    }

    public function isFinal(): bool
    {
        return $this->element instanceof Class_ && $this->element->isFinal();
    }

    public function isAbstract(): bool
    {
        return $this->element instanceof Class_ && $this->element->isAbstract();
    }

    public function isReadOnly(): bool
    {
        return $this->isNativeReadOnly() || ($this->element instanceof Class_ && $this->hasTag('readonly'));
    }

    /**
     * Check if the class uses the readonly keyword. The @readonly tag is ignored.
     */
    public function isNativeReadOnly(): bool
    {
        return $this->element instanceof Class_ && $this->element->isReadOnly();
    }

    /**
     * Get the name of the parent class, even if the parent class isn't in the code base.
     */
    public function getParentName(): ?string
    {
        if (!$this->element instanceof Class_ || !$this->element->getParent()) {
            return null;
        }
        return ltrim((string) $this->element->getParent(), '\\');
    }

    /**
     * Get the parent class, if it is in the code base.
     */
    public function getParent(): ?ClassLikeApi
    {
        $name = $this->getParentName();
        $parent = $name === null ? null : $this->codeBase->getClass($name);
        return $parent?->getKind() === ClassLikeApi::KIND_CLASS ? $parent : null;
    }

    /**
     * Get the whole chain of parent classes, nearest first.
     *
     * @return list<ClassLikeApi>
     */
    public function getParents(): array
    {
        $parents = [];
        $seen = [strtolower($this->getName()) => true];
        $parent = $this->getParent();
        while ($parent && !isset($seen[strtolower($parent->getName())])) {
            $parents[] = $parent;
            $seen[strtolower($parent->getName())] = true;
            $parent = $parent->getParent();
        }
        return $parents;
    }

    /**
     * Get the names of all parent classes, nearest first. This includes the first parent that isn't in the code base.
     *
     * @return list<string>
     */
    public function getParentNames(): array
    {
        $parents = $this->getParents();
        $names = [];
        foreach ($parents as $parent) {
            $names[] = $parent->getName();
        }
        // Add the parent that is outside the code base, if there is one.
        $last = $parents ? end($parents) : $this;
        $lastParentName = $last->getParentName();
        if ($lastParentName !== null && $last->getParent() === null) {
            $names[] = $lastParentName;
        }
        return $names;
    }

    /**
     * Get the names of all interfaces this class-like implements or extends, including inherited interfaces
     * and interfaces that aren't in the code base.
     *
     * @return list<string>
     */
    public function getInterfaceNames(): array
    {
        $names = [];
        foreach ([$this, ...$this->getParents()] as $source) {
            $source->addInterfaceNames($names);
        }
        return array_values($names);
    }

    /**
     * Get the traits this class-like uses. With $deep, also get the traits those traits use
     * and the traits used by parent classes.
     *
     * @return array<string, ClassLikeApi> Keyed by name
     */
    public function getTraits(bool $deep = false): array
    {
        return $this->collectRelated('getDirectTraits', $deep);
    }

    /**
     * Get the interfaces this class-like implements or extends. With $deep, also get inherited interfaces,
     * including the interfaces of parent classes.
     *
     * @return array<string, ClassLikeApi> Keyed by name
     */
    public function getInterfaces(bool $deep = false): array
    {
        return $this->collectRelated('getDirectInterfaces', $deep);
    }

    /**
     * Get methods keyed by name.
     *
     * @return array<string, MethodApi>
     */
    public function getMethods(bool $deep = false): array
    {
        $methods = [];
        foreach ($this->mergeMethods($deep) as $method) {
            $methods[$method->getName()] = $method;
        }
        return $methods;
    }

    /**
     * Get a method declared in this class-like, ignoring inheritance.
     */
    public function getMethod(string $name): ?MethodApi
    {
        return $this->getOwnMethods()[strtolower($name)] ?? null;
    }

    /**
     * Get properties keyed by name.
     *
     * @return array<string, PropertyApi>
     */
    public function getProperties(bool $deep = false): array
    {
        return $this->mergeMembers('getOwnProperties', $deep);
    }

    /**
     * Get constants keyed by name.
     *
     * @return array<string, ConstantApi>
     */
    public function getConstants(bool $deep = false): array
    {
        return $this->mergeMembers('getOwnConstants', $deep);
    }

    /**
     * Get the cases of an enum keyed by name. Empty for other class-likes.
     *
     * @return array<string, EnumCaseApi>
     */
    public function getCases(): array
    {
        $this->cases ??= $this->buildCases();
        return $this->cases;
    }

    /**
     * Get the type of the values of a backed enum, "int" or "string". Empty string for other class-likes.
     */
    public function getBackingType(): string
    {
        return $this->element instanceof Enum_ ? (string) $this->element->getBackedType() : '';
    }

    /**
     * Find the method this class-like's method overrides or implements, looking in the parent class and then in interfaces.
     */
    public function getParentMethod(string $name): ?MethodApi
    {
        $key = strtolower($name);
        $parentMethod = $this->getParent()?->mergeMethods(true)[$key] ?? null;
        if ($parentMethod) {
            return $parentMethod;
        }
        foreach ($this->getInterfaces(true) as $interface) {
            $interfaceMethod = $interface->mergeMethods(true)[$key] ?? null;
            if ($interfaceMethod) {
                return $interfaceMethod;
            }
        }
        return null;
    }

    /**
     * Add a copy of a method from an extension. It is included in this class-like's own and deep methods.
     */
    public function addExtensionMethod(MethodApi $method, ClassLikeApi $extension): MethodApi
    {
        $copy = $method->forExtension($this, $extension);
        $this->extensionMethods[strtolower($copy->getName())] = $copy;
        return $copy;
    }

    /**
     * Add a copy of a property from an extension. It is included in this class-like's own and deep properties.
     */
    public function addExtensionProperty(PropertyApi $property, ClassLikeApi $extension): PropertyApi
    {
        $copy = $property->forExtension($this, $extension);
        $this->extensionProperties[$copy->getName()] = $copy;
        return $copy;
    }

    /**
     * @return array<string, MethodApi> Keyed by lowercase name, as method names are case-insensitive
     */
    private function mergeMethods(bool $deep): array
    {
        $interfaceMethods = [];
        if ($deep && $this->getKind() === ClassLikeApi::KIND_INTERFACE) {
            foreach ($this->getInterfaces(true) as $interface) {
                $interfaceMethods += $interface->getOwnMethods();
            }
        }
        return $this->mergeMembers('getOwnMethods', $deep, $interfaceMethods);
    }

    /**
     * Merge members of this class-like, its traits, and its parent classes.
     * A member from a nearer class-like overrides a member from a class-like further up.
     *
     * @param array $base Members with the lowest priority
     */
    private function mergeMembers(string $ownGetter, bool $deep, array $base = []): array
    {
        if (!$deep) {
            return $this->$ownGetter();
        }
        // Start at the top of the hierarchy so members closer to this class-like override members further up.
        $members = $base;
        foreach (array_reverse([$this, ...$this->getParents()]) as $classLike) {
            $members = $classLike->$ownGetter() + $classLike->getTraitMembers($ownGetter, []) + $members;
        }
        return $members;
    }

    /**
     * Get members from the traits used by this class-like. Members from later traits win.
     *
     * @param array<string, true> $seen
     */
    private function getTraitMembers(string $ownGetter, array $seen): array
    {
        $seen[strtolower($this->getName())] = true;
        $members = [];
        foreach (array_reverse($this->getDirectTraits()) as $trait) {
            if (isset($seen[strtolower($trait->getName())])) {
                continue;
            }
            $members += $trait->$ownGetter() + $trait->getTraitMembers($ownGetter, $seen);
        }
        return $members;
    }

    /**
     * Get traits or interfaces. With $deep, include those of nested traits or interfaces and of parent classes.
     *
     * @return array<string, ClassLikeApi>
     */
    private function collectRelated(string $directGetter, bool $deep): array
    {
        $related = [];
        $sources = $deep ? [$this, ...$this->getParents()] : [$this];
        foreach ($sources as $source) {
            $source->addRelated($related, $directGetter, $deep);
        }
        return $related;
    }

    /**
     * @param array<string, ClassLikeApi> $related
     */
    private function addRelated(array &$related, string $directGetter, bool $deep): void
    {
        foreach ($this->$directGetter() as $item) {
            if (isset($related[$item->getName()])) {
                continue;
            }
            $related[$item->getName()] = $item;
            if ($deep) {
                $item->addRelated($related, $directGetter, true);
            }
        }
    }

    /**
     * @return list<ClassLikeApi>
     */
    private function getDirectTraits(): array
    {
        if ($this->element instanceof Interface_) {
            return [];
        }
        return $this->resolveAll($this->element->getUsedTraits(), ClassLikeApi::KIND_TRAIT);
    }

    /**
     * @return list<ClassLikeApi>
     */
    private function getDirectInterfaces(): array
    {
        return $this->resolveAll($this->getDirectInterfaceFqsens(), ClassLikeApi::KIND_INTERFACE);
    }

    private function getDirectInterfaceFqsens(): array
    {
        return match (true) {
            $this->element instanceof Interface_ => $this->element->getParents(),
            $this->element instanceof Class_, $this->element instanceof Enum_ => $this->element->getInterfaces(),
            default => [],
        };
    }

    /**
     * Add the names of the interfaces of this class-like, and of the interfaces those extend.
     *
     * @param array<string, string> $names Keyed by lowercase name
     */
    private function addInterfaceNames(array &$names): void
    {
        foreach ($this->getDirectInterfaceFqsens() as $fqsen) {
            $name = ltrim((string) $fqsen, '\\');
            $key = strtolower($name);
            if (isset($names[$key])) {
                continue;
            }
            $names[$key] = $name;
            $interface = $this->codeBase->getClass($name);
            if ($interface?->getKind() === ClassLikeApi::KIND_INTERFACE) {
                $interface->addInterfaceNames($names);
            }
        }
    }

    /**
     * Look up class-likes of one kind in the code base, skipping any that aren't there.
     *
     * @return list<ClassLikeApi>
     */
    private function resolveAll(array $fqsens, string $kind): array
    {
        $found = [];
        foreach ($fqsens as $fqsen) {
            $classLike = $this->codeBase->getClass((string) $fqsen);
            if ($classLike?->getKind() === $kind) {
                $found[] = $classLike;
            }
        }
        return $found;
    }

    /**
     * @return array<string, MethodApi>
     */
    private function getOwnMethods(): array
    {
        $this->declaredMethods ??= $this->buildMethods();
        // Declared methods win over methods from extensions.
        return $this->declaredMethods + $this->extensionMethods;
    }

    /**
     * @return array<string, PropertyApi>
     */
    private function getOwnProperties(): array
    {
        $this->declaredProperties ??= $this->buildProperties();
        return $this->declaredProperties + $this->extensionProperties;
    }

    /**
     * @return array<string, ConstantApi>
     */
    private function getOwnConstants(): array
    {
        $this->declaredConstants ??= $this->buildConstants();
        return $this->declaredConstants;
    }

    /**
     * @return array<string, MethodApi>
     */
    private function buildMethods(): array
    {
        $methods = [];
        foreach ($this->element->getMethods() as $method) {
            if ((string) $method->getVisibility() === 'private') {
                continue;
            }
            $methods[strtolower($method->getName())] = new MethodApi($method, $this, SourceNodes::for($method));
        }
        return $methods;
    }

    /**
     * @return array<string, PropertyApi>
     */
    private function buildProperties(): array
    {
        if ($this->element instanceof Enum_) {
            return [];
        }
        $properties = [];
        foreach ($this->element->getProperties() as $property) {
            // Private static properties are kept because that's where configuration lives.
            if ((string) $property->getVisibility() === 'private' && !$property->isStatic()) {
                continue;
            }
            $properties[$property->getName()] = new PropertyApi($property, $this, SourceNodes::for($property));
        }
        return $properties;
    }

    /**
     * @return array<string, EnumCaseApi>
     */
    private function buildCases(): array
    {
        $cases = [];
        if ($this->element instanceof Enum_) {
            foreach ($this->element->getCases() as $case) {
                $cases[$case->getName()] = new EnumCaseApi($case, $this);
            }
        }
        return $cases;
    }

    /**
     * @return array<string, ConstantApi>
     */
    private function buildConstants(): array
    {
        $constants = [];
        foreach ($this->element->getConstants() as $constant) {
            $constants[$constant->getName()] = new ConstantApi($constant, $this, SourceNodes::for($constant));
        }
        return $constants;
    }
}
