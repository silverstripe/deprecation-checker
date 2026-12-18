<?php

namespace SilverStripe\DeprecationChecker\Compare;

use InvalidArgumentException;
use LogicException;
use SilverStripe\DeprecationChecker\Command\CloneCommand;
use SilverStripe\DeprecationChecker\Model\Api;
use SilverStripe\DeprecationChecker\Model\ClassLikeApi;
use SilverStripe\DeprecationChecker\Model\ConstantApi;
use SilverStripe\DeprecationChecker\Model\EnumCaseApi;
use SilverStripe\DeprecationChecker\Model\FunctionApi;
use SilverStripe\DeprecationChecker\Model\GlobalConstantApi;
use SilverStripe\DeprecationChecker\Model\MethodApi;
use SilverStripe\DeprecationChecker\Model\ParameterApi;
use SilverStripe\DeprecationChecker\Model\PropertyApi;
use SilverStripe\DeprecationChecker\Parse\CodeBase;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Compares code between versions to find breaking API changes.
 */
class BreakingChangesComparer
{
    /**
     * A string that represents the older of the two versions
     */
    public const string FROM = 'from';

    /**
     * A string that represents the newer of the two versions
     */
    public const string TO = 'to';

    /**
     * API which has been removed, but still needs to be deprecated in the old version
     */
    public const string ACTION_DEPRECATE = 'deprecate';

    /**
     * API which was deprecated in the old version but hasn't yet been removed
     */
    public const string ACTION_REMOVE = 'remove';

    /**
     * API which was deprecated in the old version but the deprecation message is malformed in some way
     */
    public const string ACTION_FIX_DEPRECATION = 'fix-deprecation';

    /**
     * Configuration properties that represent database field or relational config.
     */
    public const array DB_AND_RELATION = [
        'db',
        'fixed_fields',
        'has_one',
        'belongs_to',
        'has_many',
        'many_many',
        'belongs_many_many',
    ];

    private OutputInterface $output;

    private array $breakingChanges = [];

    private array $actionsToTake = [];

    public function __construct(OutputInterface $output)
    {
        $this->output = $output;
    }

    /**
     * Get the list of all API breaking changes that were found.
     */
    public function getBreakingChanges(): array
    {
        return $this->breakingChanges;
    }

    /**
     * Get a list of any actions developers need to take to improve the fidelity of the comparison.
     */
    public function getActionsToTake(): array
    {
        return $this->actionsToTake;
    }

    /**
     * Compare the API in two versions of the same project and find API breaking changes.
     */
    public function compare(CodeBase $from, CodeBase $to): void
    {
        // Compare global functions that are provided in Silverstripe CMS code
        foreach ($from->getFunctions() as $functionName => $functionInfo) {
            // Note the index of this array isn't the function name, unlike with classes and interfaces.
            $this->checkGlobalFunction($functionInfo->getName(), $functionInfo, $to->getFunction($functionName));
        }

        // Compare global constants that are provided in Silverstripe CMS code
        foreach ($from->getConstants() as $constantName => $constantInfo) {
            $this->checkGlobalConstant($constantName, $constantInfo, $to->getConstant($constantName));
        }

        // Compare classes, interfaces, traits, and enums that are provided in Silverstripe CMS code
        foreach ($from->getClassLikes() as $className => $classInfo) {
            $this->checkClass($className, $classInfo, $to->getClass($className));
        }
    }

    /**
     * Check for API breaking changes in a globally-scoped constant.
     * Checks include:
     * - API existed but was removed
     * - API wasn't internal but now is
     *
     * Also includes checking for actions that need to happen e.g. if the constant wasn't deprecated.
     */
    private function checkGlobalConstant(
        string $name,
        GlobalConstantApi $constantFrom,
        ?GlobalConstantApi $constantTo
    ): void {
        $this->output->writeln("Checking globally-scoped constant $name", OutputInterface::VERBOSITY_VERY_VERBOSE);
        $fileFrom = $constantFrom->getFile();
        $module = $this->getModuleForFile($fileFrom);
        $dataFrom = [
            'name' => $name,
            'file' => $fileFrom,
            'class' => null,
            'apiType' => 'constant',
        ];
        $dataTo = [
            'name' => $name,
            'file' => $constantTo?->getFile(),
            'class' => null,
            'apiType' => 'constant',
        ];

        $this->checkForMissingApi($name, $constantFrom, $constantTo, $dataFrom, $dataTo, $module);
    }

    /**
     * Check for API breaking changes in a globally-scoped function.
     * Checks include:
     * - API existed but was removed
     * - API wasn't internal but now is
     * - API changed return type
     *
     * Additional checks are done against parameters.
     *
     * Also includes checking for actions that need to happen e.g. if the function wasn't deprecated.
     */
    private function checkGlobalFunction(
        string $name,
        FunctionApi $functionFrom,
        ?FunctionApi $functionTo
    ): void {
        $this->output->writeln("Checking globally-scoped function $name", OutputInterface::VERBOSITY_VERY_VERBOSE);
        $fileFrom = $functionFrom->getFile();
        $fileTo = $functionTo?->getFile();
        $module = $this->getModuleForFile($fileFrom);
        $dataFrom = [
            'name' => $name,
            'file' => $fileFrom,
            'apiType' => 'function',
        ];
        $dataTo = [
            'name' => $name,
            'file' => $fileTo,
            'apiType' => 'function',
        ];

        $isMissing = $this->checkForMissingApi($name, $functionFrom, $functionTo, $dataFrom, $dataTo, $module);
        if ($isMissing) {
            return;
        }

        $this->checkForSignatureChanges($functionFrom, $functionTo, $dataTo, $module);

        // Changed whether it's passed by reference (preceeded with `&`) or not
        if ($functionFrom->isByRef() !== $functionTo->isByRef()) {
            $type = $this->getTypeFromReflection($functionFrom);
            $ref = $this->getRefFromReflection($functionTo);
            $this->breakingChanges[$module]['returnByRef'][$type][$ref] = [
                ...$dataTo,
                'isNow' => (bool) $functionTo->isByRef(),
            ];
        }

        $this->checkParameters($functionFrom->getParameters(), $functionTo->getParameters(), $module);
    }

    /**
     * Check for API breaking changes in a class, interface, trait, or enum.
     * Checks include:
     * - API existed but was removed
     * - API wasn't internal but now is
     * - API changed type (e.g. was a class but became an interface)
     * - API no longer extends a parent class or implements an interface
     * - Enum changed its backing type
     * - API became abstract
     * - API became final
     *
     * Additional checks are done against enum cases, constants, properties, and methods.
     *
     * Also includes checking for actions that need to happen e.g. if the class wasn't deprecated.
     */
    private function checkClass(string $fqcn, ClassLikeApi $classFrom, ?ClassLikeApi $classTo): void
    {
        $apiTypeFrom = $classFrom->getKind();
        $apiTypeTo = $classTo?->getKind();
        $this->output->writeln("Checking $apiTypeFrom $fqcn", OutputInterface::VERBOSITY_VERY_VERBOSE);

        $fileFrom = $classFrom->getFile();
        $fileTo = $classTo?->getFile();
        $module = $this->getModuleForFile($fileFrom);
        $type = $this->getTypeFromReflection($classFrom);
        $dataFrom = [
            'name' => $fqcn,
            'file' => $fileFrom,
            'apiType' => $apiTypeFrom,
        ];
        $dataTo = [
            'name' => $fqcn,
            'file' => $fileTo,
            'apiType' => $apiTypeTo,
        ];

        $this->addApiFromExtensions($classFrom, $dataFrom, $module);
        $this->addApiFromExtensions($classTo, $dataTo, $module);

        $isMissing = $this->checkForMissingApi($fqcn, $classFrom, $classTo, $dataFrom, $dataTo, $module);
        if ($isMissing) {
            return;
        }

        $this->checkForSignatureChanges($classFrom, $classTo, $dataTo, $module);

        // Class-like has changed what type of class-like it is (e.g. from class to interface)
        if ($classFrom->getKind() !== $classTo->getKind()) {
            $this->breakingChanges[$module]['type'][$type][$fqcn] = [
                ...$dataTo,
                BreakingChangesComparer::FROM => $apiTypeFrom,
                BreakingChangesComparer::TO => $apiTypeTo,
            ];
        } else {
            $this->checkAncestors($classFrom, $classTo, $dataTo, $module);
            if ($classFrom->getKind() === ClassLikeApi::KIND_ENUM) {
                $this->checkEnum($classFrom, $classTo, $dataTo, $module);
            }
        }

        if ($classFrom->isReadOnly() !== $classTo->isReadOnly()) {
            $this->breakingChanges[$module]['readonly'][$type][$fqcn] = [
                ...$dataTo,
                'isNow' => $classTo->isReadOnly(),
            ];
        }

        $this->checkConstants($fqcn, $classFrom->getConstants(true), $classTo->getConstants(true), $module);
        $this->checkProperties($fqcn, $classFrom->getProperties(true), $classTo->getProperties(true), $module);
        $this->checkMethods($fqcn, $classFrom->getMethods(true), $classTo->getMethods(true), $classTo, $module);

        // Extensions and DataObjects can define database fields and relations
        if ($this->instanceOf($classFrom, 'SilverStripe\ORM\DataObject') || $this->instanceOf($classFrom, 'SilverStripe\Core\Extension')) {
            $this->checkDbFieldsAndRelations($fqcn, $classFrom, $classTo, $module);
        }
    }

    /**
     * Check for parent classes and interfaces that the class-like had but no longer has.
     * Report each loss once, on the class-like that dropped the direct parent or interface.
     * Classes that inherit from that class-like are not reported.
     * Each entry says if the lost parent or interface was also the source of other lost interfaces.
     */
    private function checkAncestors(ClassLikeApi $classFrom, ClassLikeApi $classTo, array $dataTo, string $module): void
    {
        if ($classFrom->getKind() === ClassLikeApi::KIND_TRAIT) {
            return;
        }
        $ref = $this->getRefFromReflection($classFrom);
        $ancestors = [
            'extends' => [$classFrom->getParentNames(), $classTo->getParentNames()],
            'implements' => [$classFrom->getInterfaceNames(), $classTo->getInterfaceNames()],
        ];
        foreach ($ancestors as $changeType => [$namesFrom, $namesTo]) {
            foreach ($namesFrom as $name) {
                if ($this->namesContain($namesTo, $name) || $this->isLossReportedElsewhere($classFrom, $classTo, $name)) {
                    continue;
                }
                $this->breakingChanges[$module][$changeType]['class']["$ref:$name"] = [
                    ...$dataTo,
                    'ancestor' => $name,
                    'losesInterfaces' => $this->losesInterfacesOf($classFrom, $classTo, $name),
                ];
            }
        }
    }

    /**
     * Check if losing an ancestor needs no report on this class-like. That is the case if:
     * - the ancestor was internal in "from"
     * - the ancestor was removed from the code base
     * - the class-like lost a direct parent or interface that had the ancestor in "from"
     * - a direct parent or interface had the ancestor in "from". In "to", it is gone from the code base or no longer has the ancestor
     *
     * The last two rules skip internal direct ancestors, because changes to internal classes are not reported.
     */
    private function isLossReportedElsewhere(ClassLikeApi $classFrom, ClassLikeApi $classTo, string $ancestor): bool
    {
        $codeBaseTo = $classTo->getCodeBase();
        $ancestorFrom = $classFrom->getCodeBase()->getClass($ancestor);
        if ($ancestorFrom?->isInternal() || ($ancestorFrom !== null && $codeBaseTo->getClass($ancestor) === null)) {
            return true;
        }
        $directAncestors = array_filter([$classFrom->getParent(), ...array_values($classFrom->getInterfaces())]);
        $directNamesTo = [...$classTo->getParentNames(), ...$classTo->getInterfaceNames()];
        foreach ($directAncestors as $directFrom) {
            if ($directFrom->isInternal() || !$this->hasAncestorNamed($directFrom, $ancestor)) {
                continue;
            }
            // The class-like dropped this direct ancestor.
            if (!$this->namesContain($directNamesTo, $directFrom->getName())) {
                return true;
            }
            $directTo = $codeBaseTo->getClass($directFrom->getName());
            if ($directTo === null || !$this->hasAncestorNamed($directTo, $ancestor)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check if the lost ancestor was the source of other interfaces that the class-like lost.
     * Internal interfaces are ignored.
     */
    private function losesInterfacesOf(ClassLikeApi $classFrom, ClassLikeApi $classTo, string $ancestor): bool
    {
        $codeBaseFrom = $classFrom->getCodeBase();
        $ancestorFrom = $codeBaseFrom->getClass($ancestor);
        if ($ancestorFrom === null) {
            return false;
        }
        foreach ($classFrom->getInterfaceNames() as $interfaceName) {
            if ($this->namesContain($classTo->getInterfaceNames(), $interfaceName)) {
                continue;
            }
            if ($codeBaseFrom->getClass($interfaceName)?->isInternal()) {
                continue;
            }
            if ($this->namesContain($ancestorFrom->getInterfaceNames(), $interfaceName)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check if a parent class or interface of the class-like has this name.
     */
    private function hasAncestorNamed(ClassLikeApi $class, string $name): bool
    {
        return $this->namesContain([...$class->getParentNames(), ...$class->getInterfaceNames()], $name);
    }

    /**
     * Check if a list of class names has this name. Class names are case-insensitive.
     *
     * @param string[] $names
     */
    private function namesContain(array $names, string $name): bool
    {
        return in_array(strtolower($name), array_map('strtolower', $names), true);
    }

    /**
     * Check for API breaking changes that are specific to enums: backing type and cases.
     */
    private function checkEnum(ClassLikeApi $enumFrom, ClassLikeApi $enumTo, array $dataTo, string $module): void
    {
        if ($enumFrom->getBackingType() !== $enumTo->getBackingType()) {
            $this->breakingChanges[$module]['backingType']['class'][$enumFrom->getName()] = [
                ...$dataTo,
                BreakingChangesComparer::FROM => $enumFrom->getBackingType(),
                BreakingChangesComparer::TO => $enumTo->getBackingType(),
            ];
        }
        foreach ($enumFrom->getCases() as $caseName => $case) {
            $this->checkEnumCase($caseName, $case, $enumTo->getCases()[$caseName] ?? null, $module);
        }
    }

    /**
     * Check for API breaking changes in an enum case.
     * Checks include:
     * - API existed but was removed
     * - API wasn't internal but now is
     * - API changed backing value
     *
     * Also includes checking for actions that need to happen e.g. if the case wasn't deprecated.
     */
    private function checkEnumCase(string $name, EnumCaseApi $caseFrom, ?EnumCaseApi $caseTo, string $module): void
    {
        $this->output->writeln("Checking enum case $name", OutputInterface::VERBOSITY_VERY_VERBOSE);
        $classFrom = $caseFrom->getClass();
        $dataFrom = [
            'name' => $name,
            'file' => $classFrom->getFile(),
            'class' => $classFrom->getName(),
            'apiType' => 'enum case',
        ];
        $dataTo = [
            ...$dataFrom,
            'file' => $caseTo?->getClass()->getFile(),
        ];

        if ($this->checkForMissingApi($name, $caseFrom, $caseTo, $dataFrom, $dataTo, $module)) {
            return;
        }

        if ($caseFrom->getEvaluatedValue() !== $caseTo->getEvaluatedValue()) {
            $this->breakingChanges[$module]['value']['case'][$this->getRefFromReflection($caseFrom)] = [
                ...$dataTo,
                BreakingChangesComparer::FROM => $caseFrom->getValue(),
                BreakingChangesComparer::TO => $caseTo->getValue(),
            ];
        }
    }

    /**
     * Add public methods and configuration from extensions.
     * API in extensions that are applied to an extension directly in the class are considered part of that class's API.
     */
    private function addApiFromExtensions(?ClassLikeApi $class, array $data, string $module): void
    {
        $classProperties = $class?->getProperties();
        foreach ($this->getExtensions($class, $data, $module) as $extension) {
            // Add public methods and config properties if the class doesn't have them already.
            foreach ($extension->getMethods(true) as $method) {
                if ($method->getVisibility() === 'public' && !$class->getMethod($method->getName())) {
                    $class->addExtensionMethod($method, $extension);
                }
            }
            foreach ($extension->getProperties(true) as $property) {
                if ($this->propertyIsConfig($property) && !array_key_exists($property->getName(), $classProperties)) {
                    $class->addExtensionProperty($property, $extension);
                }
            }
        }
    }

    /**
     * Get all extensions that are explicitly applied to a class.
     * @return array<string, ClassLikeApi>
     */
    private function getExtensions(?ClassLikeApi $class, array $data, string $module): array
    {
        $extensions = [];
        $extensionsProperty = $class?->getProperties()['extensions'] ?? null;
        if (!$extensionsProperty) {
            return [];
        }
        $type = $this->getTypeFromReflection($class);
        $ref = $this->getRefFromReflection($class);
        foreach (DefaultValues::extensionClasses($extensionsProperty->getDefaultNode()) as $extensionFQCN) {
            // Null means the item isn't SomeClass::class
            if ($extensionFQCN === null) {
                if (!empty($data)) {
                    $this->actionsToTake[$module][BreakingChangesComparer::ACTION_DEPRECATE][$type][$ref] = [
                        ...$data,
                        'message' => 'The value for the $extensions configuration property has an unexpected format or type.',
                    ];
                }
                continue;
            }
            $extension = $class->getCodeBase()->getClass($extensionFQCN);
            if (!$this->apiExists($extension)) {
                if (!empty($data)) {
                    $this->actionsToTake[$module][BreakingChangesComparer::ACTION_DEPRECATE][$type][$ref] = [
                        ...$data,
                        'message' => "The '$extensionFQCN' class referenced in the \$extensions configuration property doesn't exist.",
                    ];
                }
                continue;
            }
            $extensions[$extensionFQCN] = $extension;
        }
        return $extensions;
    }

    /**
     * Check for API breaking changes in all constants for a class.
     *
     * @param array<string,ConstantApi> $constsFrom
     * @param array<string,ConstantApi> $constsTo
     */
    private function checkConstants(string $className, array $constsFrom, array $constsTo, string $module): void
    {
        // Compare consts that have the same name in both versions or removed in the new one
        foreach ($constsFrom as $constName => $const) {
            $constClass = $const->getClass();
            // Skip comparison where the API used to be in a parent class or explicitly in a trait and wasn't overridden
            if ($constClass?->getName() !== $className) {
                continue;
            }
            // Skip comparison where the API used to exist on the parent class
            // i.e. even if it is explicitly overridden in the subclass, only the superclass needs to report the changes.
            if ($constClass?->getParent()?->getConstants(true)[$constName] ?? false) {
                continue;
            }
            $this->checkConstant($constName, $const, $constsTo[$constName] ?? null, $module);
        }
    }

    /**
     * Check for API breaking changes in a constant.
     * Checks include:
     * - API existed but was removed
     * - API wasn't internal but now is
     * - API changed type
     * - API changed visibility
     * - API became final
     *
     * Also includes checking for actions that need to happen e.g. if the const wasn't deprecated.
     */
    private function checkConstant(
        string $name,
        ConstantApi $constFrom,
        ?ConstantApi $constTo,
        string $module
    ): void {
        $this->output->writeln("Checking constant $name", OutputInterface::VERBOSITY_VERY_VERBOSE);
        $classFrom = $constFrom->getClass();
        $fileFrom = $classFrom?->getFile() ?? null;
        $dataFrom = [
            'name' => $name,
            'file' => $fileFrom,
            'class' => $classFrom?->getName(),
            'apiType' => 'constant',
        ];
        $classTo = $constTo?->getClass();
        $fileTo = $classTo?->getFile() ?? null;
        $dataTo = [
            'name' => $name,
            'file' => $fileTo,
            // Note we intentionally use $classFrom here because that's the reference we want in the changelog.
            // It's possible for example that the code was refactored into a trait in the new version which would
            // result in $classTo being the trait, NOT the class we're actually looking at.
            'class' => $classFrom?->getName(),
            'apiType' => 'constant',
        ];

        $isMissing = $this->checkForMissingApi($name, $constFrom, $constTo, $dataFrom, $dataTo, $module);
        if ($isMissing) {
            return;
        }

        $this->checkForSignatureChanges($constFrom, $constTo, $dataTo, $module);
    }

    /**
     * Check for API breaking changes in all properties for a class.
     *
     * @param array<string,PropertyApi> $propertiesFrom
     * @param array<string,PropertyApi> $propertiesTo
     */
    private function checkProperties(string $className, array $propertiesFrom, array $propertiesTo, string $module): void
    {
        // Compare properties that have the same name in both versions or removed in the new one
        foreach ($propertiesFrom as $propertyName => $property) {
            $propertyClass = $property->getClass();
            // Skip comparison where the API used to be in a parent class or explicitly in a trait and wasn't overridden
            if ($propertyClass?->getName() !== $className) {
                continue;
            }
            // Skip comparison where the API used to exist on the parent class
            // i.e. even if it is explicitly overridden in the subclass, only the superclass needs to report the changes.
            if ($propertyClass?->getParent()?->getProperties(true)[$propertyName] ?? false) {
                continue;
            }
            $this->checkProperty($propertyName, $property, $propertiesTo[$propertyName] ?? null, $module);
        }
    }

    /**
     * Check for API breaking changes in a property.
     * Checks include:
     * - API existed but was removed
     * - API wasn't internal but now is
     * - API changed type
     * - API changed visibility
     * - API changed write visibility
     * - API changed whether it's static
     * - API changed whether it's read-only
     * - API became final
     *
     * Also includes checking for actions that need to happen e.g. if the const wasn't deprecated.
     */
    private function checkProperty(
        string $name,
        PropertyApi $propertyFrom,
        ?PropertyApi $propertyTo,
        string $module
    ): void {
        $this->output->writeln("Checking property $name", OutputInterface::VERBOSITY_VERY_VERBOSE);
        $type = $this->getTypeFromReflection($propertyFrom);
        $ref = $this->getRefFromReflection($propertyFrom);
        $classFrom = $propertyFrom->getClass();
        $fileFrom = $classFrom?->getFile() ?? null;
        $dataFrom = [
            'name' => $name,
            'file' => $fileFrom,
            'class' => $classFrom?->getName(),
            'apiType' => $this->propertyIsConfig($propertyFrom) ? 'config' : 'property',
        ];
        $classTo = $propertyTo?->getClass();
        $fileTo = $classTo?->getFile() ?? null;
        $dataTo = [
            'name' => $name,
            'file' => $fileTo,
            // Note we intentionally use $classFrom here because that's the reference we want in the changelog.
            // It's possible for example that the code was refactored into a trait in the new version which would
            // result in $classTo being the trait, NOT the class we're actually looking at.
            'class' => $classFrom?->getName(),
            'apiType' => $this->propertyIsConfig($propertyTo) ? 'config' : 'property',
        ];

        $isMissing = $this->checkForMissingApi($name, $propertyFrom, $propertyTo, $dataFrom, $dataTo, $module);
        if ($isMissing) {
            return;
        }

        $this->checkForSignatureChanges($propertyFrom, $propertyTo, $dataTo, $module);

        // Skip config properties. Changes to them are reported as config changes.
        if ($propertyFrom->isStatic() !== $propertyTo->isStatic()
            && !$this->propertyIsConfig($propertyFrom)
            && !$this->propertyIsConfig($propertyTo)
        ) {
            $this->breakingChanges[$module]['static'][$type][$ref] = [
                ...$dataTo,
                'isNow' => $propertyTo->isStatic(),
            ];
        }

        if ($propertyFrom->isReadOnly() !== $propertyTo->isReadOnly()) {
            $this->breakingChanges[$module]['readonly'][$type][$ref] = [
                ...$dataTo,
                'isNow' => $propertyTo->isReadOnly(),
            ];
        } else {
            // A readonly change is already reported. It changes the write rules, so skip the write visibility check.
            $this->checkWriteVisibility($propertyFrom, $propertyTo, $dataTo, $type, $ref, $module);
        }

        // Skip checking value changes for database fields and relations.
        // Those are specifically checked in more detail in a separate step.
        if (in_array($name, BreakingChangesComparer::DB_AND_RELATION) &&
            ($this->instanceOf($classFrom, 'SilverStripe\ORM\DataObject') || $this->instanceOf($classFrom, 'SilverStripe\Core\Extension'))
        ) {
            return;
        }

        // Check for changes to the default value of configuration property
        if ($this->propertyIsConfig($propertyFrom)) {
            // Compare the values as strings or arrays as that's much easier
            $propertyValueFrom = DefaultValues::forProperty($propertyFrom->getDefaultNode(), $classFrom->getName());
            $propertyValueTo = DefaultValues::forProperty($propertyTo->getDefaultNode(), $classTo->getName());
            if ($this->defaultValuesDiffer($propertyValueFrom, $propertyValueTo)) {
                if (is_array($propertyValueFrom) && is_array($propertyValueTo)) {
                    $this->breakingChanges[$module]['default-array'][$type][$ref] = $dataTo;
                } else {
                    if (is_array($propertyValueFrom)) {
                        if (empty($propertyValueFrom)) {
                            $propertyValueFrom = '[]';
                        } else {
                            $propertyValueFrom = 'array';
                        }
                    }
                    if (is_array($propertyValueTo)) {
                        if (empty($propertyValueTo)) {
                            $propertyValueTo = '[]';
                        } else {
                            $propertyValueTo = 'array';
                        }
                    }
                    $this->breakingChanges[$module]['default'][$type][$ref] = [
                        ...$dataTo,
                        BreakingChangesComparer::FROM => $propertyValueFrom,
                        BreakingChangesComparer::TO => $propertyValueTo,
                    ];
                }
            }
        }
    }

    /**
     * Check if the write visibility of a property changed.
     * Properties without asymmetric visibility are skipped, because their visibility change is already reported.
     */
    private function checkWriteVisibility(
        PropertyApi $propertyFrom,
        PropertyApi $propertyTo,
        array $dataTo,
        string $type,
        string $ref,
        string $module
    ): void {
        if ($propertyFrom->getWriteVisibility() === '' && $propertyTo->getWriteVisibility() === '') {
            return;
        }
        $writeFrom = $propertyFrom->getEffectiveWriteVisibility();
        $writeTo = $propertyTo->getEffectiveWriteVisibility();
        if ($writeFrom !== $writeTo) {
            $this->breakingChanges[$module]['writeVisibility'][$type][$ref] = [
                ...$dataTo,
                BreakingChangesComparer::FROM => $writeFrom,
                BreakingChangesComparer::TO => $writeTo,
            ];
        }
    }

    /**
     * Check for API breaking changes in all methods for a class.
     *
     * @param array<string,MethodApi> $methodsFrom
     * @param array<string,MethodApi> $methodsTo
     */
    private function checkMethods(string $className, array $methodsFrom, array $methodsTo, ClassLikeApi $classTo, string $module): void
    {
        // Compare methods that have the same name in both versions or removed in the new one
        foreach ($methodsFrom as $methodName => $method) {
            $methodClass = $method->getClass();
            // Skip comparison where the API used to be in a parent class or explicitly in a trait and wasn't overridden
            if ($methodClass?->getName() !== $className) {
                continue;
            }
            // Skip comparison where the API used to exist on the parent class
            // i.e. even if it is explicitly overridden in the subclass, only the superclass needs to report the changes.
            if ($methodClass?->getParentMethod($methodName)) {
                continue;
            }
            $this->checkMethod($methodName, $method, $methodsTo[$methodName] ?? null, $module);
        }
    }

    /**
     * Check for API breaking changes in a method.
     * Checks include:
     * - API existed but was removed
     * - API wasn't internal but now is
     * - API changed return type
     * - API changed visibility
     * - API changed whether it returns by reference
     * - API became abstract
     * - API became final
     *
     * Additional checks are done against parameters.
     *
     * Also includes checking for actions that need to happen e.g. if the method wasn't deprecated.
     */
    private function checkMethod(
        string $name,
        MethodApi $methodFrom,
        ?MethodApi $methodTo,
        string $module
    ): void {
        $this->output->writeln("Checking method $name", OutputInterface::VERBOSITY_VERY_VERBOSE);
        $classFrom = $methodFrom->getClass();
        $fileFrom = $classFrom?->getFile() ?? null;
        $dataFrom = [
            'name' => $name,
            'file' => $fileFrom,
            'class' => $classFrom?->getName(),
            'apiType' => 'method',
        ];
        $classTo = $methodTo?->getClass();
        $fileTo = $classTo?->getFile() ?? null;
        $dataTo = [
            'name' => $name,
            'file' => $fileTo,
            // Note we intentionally use $classFrom here because that's the reference we want in the changelog.
            // It's possible for example that the code was refactored into a trait in the new version which would
            // result in $classTo being the trait, NOT the class we're actually looking at.
            'class' => $classFrom?->getName(),
            'apiType' => 'method',
        ];

        $isMissing = $this->checkForMissingApi($name, $methodFrom, $methodTo, $dataFrom, $dataTo, $module);
        if ($isMissing) {
            return;
        }

        $this->checkForSignatureChanges($methodFrom, $methodTo, $dataTo, $module);

        // Check if the method changed whether it's static
        if ($methodFrom->isStatic() !== $methodTo->isStatic()) {
            $type = $this->getTypeFromReflection($methodTo);
            $ref = $this->getRefFromReflection($methodTo);
            $this->breakingChanges[$module]['static'][$type][$ref] = [
                ...$dataTo,
                'isNow' => $methodTo->isStatic(),
            ];
        }

        // Changed whether it's passed by reference (preceeded with `&`) or not
        if ($methodFrom->isByRef() !== $methodTo->isByRef()) {
            $type = $this->getTypeFromReflection($methodTo);
            $ref = $this->getRefFromReflection($methodTo);
            $this->breakingChanges[$module]['returnByRef'][$type][$ref] = [
                ...$dataTo,
                'isNow' => (bool) $methodTo->isByRef(),
            ];
        }

        $this->checkParameters($methodFrom->getParameters(), $methodTo->getParameters(), $module);
    }

    /**
     * Check for API breaking changes in db field and relational configuration defined on the class or explicit extensions
     */
    private function checkDbFieldsAndRelations(string $fqcn, ClassLikeApi $classFrom, ClassLikeApi $classTo, string $module): void
    {
        $baseRef = $this->getRefFromReflection($classFrom);

        // Check $db
        $dbFrom = $this->getArrayConfigValue($classFrom, 'db', $module);
        $dbTo = $this->getArrayConfigValue($classTo, 'db', $module);
        $this->checkDbAndSimpleRelation($fqcn, $dbFrom, $dbTo, 'db', 'database field', $baseRef, $module);

        // Check $fixed_fields
        $fixedFrom = $this->getArrayConfigValue($classFrom, 'fixed_fields', $module);
        $fixedTo = $this->getArrayConfigValue($classTo, 'fixed_fields', $module);
        $this->checkDbAndSimpleRelation($fqcn, $fixedFrom, $fixedTo, 'fixed_fields', 'fixed database field', $baseRef, $module);

        // Check $has_one
        $hasOneFrom = $this->getArrayConfigValue($classFrom, 'has_one', $module);
        $hasOneTo = $this->getArrayConfigValue($classTo, 'has_one', $module);
        $this->checkHasOne($fqcn, $hasOneFrom, $hasOneTo, $baseRef, $module);

        // Check $belongs_to
        $belongsToFrom = $this->getArrayConfigValue($classFrom, 'belongs_to', $module);
        $belongsToTo = $this->getArrayConfigValue($classTo, 'belongs_to', $module);
        $this->checkDbAndSimpleRelation($fqcn, $belongsToFrom, $belongsToTo, 'belongs_to', '`belongs_to` relation', $baseRef, $module);

        // Check $has_many
        $hasManyFrom = $this->getArrayConfigValue($classFrom, 'has_many', $module);
        $hasManyTo = $this->getArrayConfigValue($classTo, 'has_many', $module);
        $this->checkDbAndSimpleRelation($fqcn, $hasManyFrom, $hasManyTo, 'has_many', '`has_many` relation', $baseRef, $module);

        // Check $belongs_many_many
        $belongsManyFrom = $this->getArrayConfigValue($classFrom, 'belongs_many_many', $module);
        $belongsManyTo = $this->getArrayConfigValue($classTo, 'belongs_many_many', $module);
        $this->checkDbAndSimpleRelation($fqcn, $belongsManyFrom, $belongsManyTo, 'belongs_many_many', '`belongs_many_many` relation', $baseRef, $module);

        // Check $many_many
        $manyManyFrom = $this->getArrayConfigValue($classFrom, 'many_many', $module);
        $manyManyTo = $this->getArrayConfigValue($classTo, 'many_many', $module);
        $this->checkManyMany($fqcn, $manyManyFrom, $manyManyTo, $baseRef, $module);
    }

    /**
     * Check for API breaking changes in database fields and simple relation types.
     * Checks include:
     * - API existed but was removed
     * - API changed database field type or relation class
     */
    private function checkDbAndSimpleRelation(
        string $fqcn,
        array $configFrom,
        array $configTo,
        string $dataType,
        string $apiType,
        string $baseRef,
        string $module
    ): void {
        // Sorting makes this easier to debug
        ksort($configFrom);
        ksort($configTo);
        foreach ($configFrom as $key => $value) {
            $ref = "{$baseRef}.{$dataType}-{$key}";
            $data = [
                'name' => trim($key, "'"),
                'apiType' => $apiType,
                'class' => $fqcn,
            ];

            // Check if relation/field has been removed
            if (!array_key_exists($key, $configTo)) {
                $this->breakingChanges[$module]['removed'][$dataType][$ref] = $data;
                continue;
            }

            // Check if relation/field class has changed
            if ($value !== $configTo[$key]) {
                $this->breakingChanges[$module]['type'][$dataType][$ref] = [
                    ...$data,
                    BreakingChangesComparer::FROM => $value,
                    BreakingChangesComparer::TO => $configTo[$key],
                ];
            }
        }
    }

    /**
     * Check for API breaking changes in has_one relations.
     * Checks include:
     * - API existed but was removed
     * - API changed relation class
     * - API changed whether it's multi-relational or not
     */
    private function checkHasOne(string $fqcn, array $hasOneFrom, array $hasOneTo, string $baseRef, string $module): void
    {
        // Sorting makes this easier to debug
        ksort($hasOneFrom);
        ksort($hasOneTo);
        $type = 'has_one';
        foreach ($hasOneFrom as $key => $value) {
            $ref = "{$baseRef}.{$type}-{$key}";
            $data = [
                'name' => trim($key, "'"),
                'apiType' => '`has_one` relation',
                'class' => $fqcn,
            ];

            // Check if relation has been removed
            if (!array_key_exists($key, $hasOneTo)) {
                $this->breakingChanges[$module]['removed'][$type][$ref] = $data;
                continue;
            }

            // Check if relation class has changed
            $fromClass = $value['class'] ?? $value;
            $toClass = $hasOneTo[$key]['class'] ?? $hasOneTo[$key];
            if ($fromClass !== $toClass) {
                $this->breakingChanges[$module]['type'][$type][$ref] = [
                    ...$data,
                    BreakingChangesComparer::FROM => $fromClass,
                    BreakingChangesComparer::TO => $toClass,
                ];
            }

            // Check if multirelational has changed
            $fromMultiRelational = $value['multirelational'] ?? false;
            $toMultiRelational = $hasOneTo[$key]['multirelational'] ?? false;
            if ($fromMultiRelational !== $toMultiRelational) {
                $this->breakingChanges[$module]['multirelational'][$type][$ref] = [
                    ...$data,
                    // DefaultValues::forProperty() gives constants such as true as strings
                    'isNow' => filter_var($toMultiRelational, FILTER_VALIDATE_BOOL),
                ];
            }
        }
    }

    /**
     * Check for API breaking changes in many_many relations.
     * Checks include:
     * - API existed but was removed
     * - API changed relation class
     * - API changed whether it's a "through" relation or not
     * - API changed some of its "through" data
     */
    private function checkManyMany(string $fqcn, array $manyManyFrom, array $manyManyTo, string $baseRef, string $module): void
    {
        // Sorting makes this easier to debug
        ksort($manyManyFrom);
        ksort($manyManyTo);
        $type = 'many_many';
        foreach ($manyManyFrom as $key => $valueFrom) {
            $ref = "{$baseRef}.{$type}-{$key}";
            $data = [
                'name' => trim($key, "'"),
                'apiType' => '`many_many` relation',
                'class' => $fqcn,
            ];

            // Check if relation has been removed
            if (!array_key_exists($key, $manyManyTo)) {
                $this->breakingChanges[$module]['removed'][$type][$ref] = $data;
                continue;
            }

            $valueTo = $manyManyTo[$key];

            // Check if they're both regular many_many
            $fromIsThrough = is_array($valueFrom);
            $toIsThrough = is_array($valueTo);
            if (!$fromIsThrough && !$toIsThrough) {
                // Check if relation class has changed
                if ($valueFrom !== $valueTo) {
                    $this->breakingChanges[$module]['type'][$type][$ref] = [
                        ...$data,
                        BreakingChangesComparer::FROM => $valueFrom,
                        BreakingChangesComparer::TO => $valueTo,
                    ];
                }
                // We don't need to check through config because there is none
                continue;
            }

            // Check if it's changing whether it's a many_many through relation
            if ($fromIsThrough !== $toIsThrough) {
                $this->breakingChanges[$module]['through'][$type][$ref] = [
                    ...$data,
                    'isNow' => $toIsThrough,
                ];
                continue;
            }

            // Check if the through config has changed
            if ($valueFrom !== $valueTo) {
                $this->breakingChanges[$module]['through-data'][$type][$ref] = $data;
            }
        }
    }

    /**
     * Get the value of an array config property, such as `$db` or `$has_one`
     */
    private function getArrayConfigValue(ClassLikeApi $class, string $property, string $module)
    {
        $properties = [];
        $extensions = $this->getExtensions($class, [], $module);
        foreach ($extensions as $extension) {
            $properties[] = $extension->getProperties(true)[$property] ?? null;
        }
        // Add property from class last, as it has higher priority than extension config
        $properties[] = $class->getProperties(true)[$property] ?? null;

        $value = [];
        foreach (array_filter($properties) as $property) {
            if (!$this->propertyIsConfig($property)) {
                continue;
            }
            $value = array_merge($value, DefaultValues::forProperty($property->getDefaultNode(), $class->getName()));
        }
        return $value;
    }

    /**
     * Check for API breaking changes in all parameters for a function or method.
     *
     * @param array<string,ParameterApi> $parametersFrom
     * @param array<string,ParameterApi> $parametersTo
     */
    private function checkParameters(array $parametersFrom, array $parametersTo, string $module): void
    {
        // Compare parameters that have the same name in both versions or removed in the new one
        $count = 0;
        $notNew = [];
        foreach ($parametersFrom as $paramName => $parameter) {
            $paramTo = $parametersTo[$paramName] ?? null;
            if ($paramTo === null) {
                // Assume params in the same position are the same param, just renamed.
                $paramTo = array_values($parametersTo)[$count] ?? null;
                $notNew[$paramTo?->getName() ?? ''] = true;
            }
            $this->checkParameter($paramName, $parameter, $paramTo, $module);
            $count++;
        }

        // New params are also breaking API changes so we need to be aware of those
        $newParams = array_diff_key($parametersTo, $parametersFrom, $notNew);
        $type = null;
        foreach ($newParams as $paramName => $newParam) {
            $ref = $this->getRefFromReflection($newParam);
            $type ??= $this->getTypeFromReflection($newParam);
            $this->breakingChanges[$module]['new'][$type][$ref] = [
                'name' => $paramName,
                'hint' => $newParam->getType(),
                'function' => $newParam->getFunction()?->getName(),
                'method' => $newParam->getMethod()?->getName(),
                'class' => $newParam->getClass()?->getName(),
                'apiType' => 'parameter',
            ];
        }
    }

    /**
     * Check for API breaking changes in a parameter.
     * Checks include:
     * - API existed but was removed
     * - API changed type
     * - API changed whether it's variadic or not
     * - API changed whether it's passed by reference or not
     * - API changed default value
     */
    private function checkParameter(
        string $name,
        ParameterApi $parameterFrom,
        ?ParameterApi $parameterTo,
        string $module
    ): void {
        $this->output->writeln("Checking parameter $name", OutputInterface::VERBOSITY_VERY_VERBOSE);
        $classFrom = $parameterFrom->getClass();
        $fileFrom = $classFrom ? $classFrom->getFile() : $parameterFrom->getFunction()?->getFile();
        $type = $this->getTypeFromReflection($parameterFrom);
        $dataFrom = [
            'name' => $name,
            'file' => $fileFrom,
            'function' => $parameterFrom->getFunction()?->getName(),
            'method' => $parameterFrom->getMethod()?->getName(),
            'class' => $classFrom?->getName(),
            'apiType' => 'parameter',
        ];
        $classTo = $parameterTo?->getClass();
        $fileTo = $classTo ? $classTo->getFile() : $parameterTo?->getFunction()?->getFile();
        $dataTo = [
            'name' => $name,
            'file' => $fileTo,
            'function' => $parameterTo?->getFunction()?->getName(),
            'method' => $parameterTo?->getMethod()?->getName(),
            // Note we intentionally use $classFrom here because that's the reference we want in the changelog.
            // It's possible for example that the code was refactored into a trait in the new version which would
            // result in $classTo being the trait, NOT the class we're actually looking at.
            'class' => $classFrom?->getName(),
            'apiType' => 'parameter',
        ];

        // Check if param has been removed
        $isMissing = $this->checkForMissingApi($name, $parameterFrom, $parameterTo, $dataFrom, $dataTo, $module);
        if ($isMissing) {
            return;
        }

        // Check for type changes
        $ref = $this->getRefFromReflection($parameterTo);
        if ($this->paramHintChanged($parameterFrom, $parameterTo)) {
            $this->breakingChanges[$module]['type'][$type][$ref] = [
                ...$dataTo,
                BreakingChangesComparer::FROM => $parameterFrom->getType(),
                BreakingChangesComparer::TO => $parameterTo->getType(),
            ];
        }

        // Check if param was renamed
        if ($parameterTo->getName() !== $name) {
            $this->breakingChanges[$module]['renamed'][$type][$ref] = [
                ...$dataTo,
                BreakingChangesComparer::FROM => $name,
                BreakingChangesComparer::TO => $parameterTo->getName(),
            ];
        }

        // Changed whether it's variable-length (preceded with `...`) or not
        if ($parameterFrom->isVariadic() !== $parameterTo->isVariadic()) {
            $this->breakingChanges[$module]['variadic'][$type][$ref] = [
                ...$dataTo,
                'isNow' => $parameterTo->isVariadic(),
            ];
        }

        // Changed whether it's passed by reference (preceeded with `&`) or not
        if ($parameterFrom->isByRef() !== $parameterTo->isByRef()) {
            $this->breakingChanges[$module]['passByRef'][$type][$ref] = [
                ...$dataTo,
                'isNow' => $parameterTo->isByRef(),
            ];
        }

        // Change to the default value
        if ($this->defaultValuesDiffer($parameterFrom->getDefault(), $parameterTo->getDefault())) {
            $this->breakingChanges[$module]['default'][$type][$ref] = [
                ...$dataTo,
                BreakingChangesComparer::FROM => $parameterFrom->getDefault(),
                BreakingChangesComparer::TO => $parameterTo->getDefault(),
            ];
        }
    }

    /**
     * Check if the type hint of a paramater has changed or not.
     */
    private function paramHintChanged(ParameterApi $parameterFrom, ?ParameterApi $parameterTo): bool
    {
        $typeFrom = $parameterFrom->getType();
        $typeTo = $parameterTo->getType();
        // No change
        if ($typeFrom === $typeTo) {
            return false;
        }

        // `string $something = null` is the same as `?string $something = null`
        // But don't ignore if the `string` part changes - i.e. `?string` and `?int` are not the same!
        if ($this->isNullableParam($parameterFrom) || $this->isNullableParam($parameterTo)) {
            return $this->typeWithoutNull($typeFrom) !== $this->typeWithoutNull($typeTo);
        }

        return true;
    }

    /**
     * Check if a parameter accepts null, either because of its type or because null is its default.
     */
    private function isNullableParam(ParameterApi $parameter): bool
    {
        // Defaults are printed as written, so null can be in any case.
        return strtolower((string) $parameter->getDefault()) === 'null'
            || in_array('null', explode('|', $parameter->getType()), true);
    }

    /**
     * Get the parts of a type, in order, without null.
     *
     * @return string[]
     */
    private function typeWithoutNull(string $type): array
    {
        $parts = [];
        foreach (explode('|', $type) as $part) {
            if ($part !== 'null') {
                $parts[] = $part;
            }
        }
        return $parts;
    }

    /**
     * Check if the default value for two params are materially different.
     * Ignores changes that don't affect anything, such as whether single or double quotes are used.
     */
    private function defaultValuesDiffer(mixed $valueFrom, mixed $valueTo): bool
    {
        if ($valueFrom !== $valueTo) {
            // I think it IS always a string, but the API doesn't guarantee that.
            // For safety, anything that isn't a string just gets a straight equality check.
            if (!is_string($valueFrom) || !is_string($valueTo)) {
                return $valueFrom !== $valueTo;
            }
            // See if the quote types are all that changed.
            // The values are RAW - i.e. string values include their surrounding quotes.
            // This is a very naive way to check if the quotes are all that changed - there are probably a lot of edge cases.
            $fromUseSingleQuote = str_replace(['\\"', '"'], "'", $valueFrom);
            $toUseSingleQuote = str_replace(['\\"', '"'], "'", $valueTo);
            return $fromUseSingleQuote !== $toUseSingleQuote;
        }
        return false;
    }

    /**
     * Checks to see if API was either removed, or became internal in the new version.
     * Also checks for any actions that need to be taken, e.g. deprecate in the old version.
     *
     * @return bool True if further comparisons should be skipped (e.g. the API is missing in the new version)
     */
    private function checkForMissingApi(
        string $name,
        Api $reflectionFrom,
        ?Api $reflectionTo,
        array $dataFrom,
        array $dataTo,
        string $module
    ): bool {
        // Skip check if the old version came from an extension.
        // It'll be checked against the extension itself instead.
        if ($reflectionFrom->getExtensionClass() !== null) {
            return true;
        }

        $type = $this->getTypeFromReflection($reflectionFrom);
        $ref = $this->getRefFromReflection($reflectionFrom);

        // If the API was already internal, we don't need to do anything.
        if ($reflectionFrom->isInternal()) {
            return true;
        }
        // If the API was already private (but not config), we don't need to do anything.
        if ($this->getVisibilityFromReflection($reflectionFrom) === 'private'
            && (!($reflectionFrom instanceof PropertyApi) || !$this->propertyIsConfig($reflectionFrom))
        ) {
            return true;
        }

        // Check if API went missing
        if ($reflectionTo === null || $dataTo['file'] === null) {
            // Constructors don't need any actions if there were no params
            if ($reflectionFrom instanceof MethodApi
                && $name === '__construct'
                && count($reflectionFrom->getParameters()) === 0
            ) {
                return true;
            }

            // Mark whether we still need to deprecate it, and note the breaking change.
            // Note params can't be marked deprecated.
            if ($type !== 'param' && !$reflectionFrom->isDeprecated()) {
                $this->actionsToTake[$module][BreakingChangesComparer::ACTION_DEPRECATE][$type][$ref] = [
                    ...$dataFrom,
                    'message' => 'This API was removed, but hasn\'t been deprecated.',
                ];
            }
            // Note the breaking change.
            $this->breakingChanges[$module]['removed'][$type][$ref] = [
                ...$dataFrom,
                'message' => $this->getDeprecationMessage($name, $reflectionFrom, $dataFrom, $module),
            ];
            return true;
        }

        // API didn't used to be @internal, but it is now (removes it from our public API surface)
        if (!$reflectionFrom->isInternal() && $reflectionTo->isInternal()) {
            if ($type !== 'param' && !$reflectionFrom->isDeprecated()) {
                $this->actionsToTake[$module][BreakingChangesComparer::ACTION_DEPRECATE][$type][$ref] = [
                    ...$dataFrom,
                    'message' => 'This API was made @internal, but hasn\'t been deprecated.',
                ];
            }
            if ($type === 'config') {
                // @internal config is literally removed, because it won't be picked up as config anymore.
                $this->breakingChanges[$module]['removed'][$type][$ref] = [
                    ...$dataFrom,
                    'message' => $this->getDeprecationMessage($name, $reflectionFrom, $dataFrom, $module),
                ];
            } else {
                $this->breakingChanges[$module]['internal'][$type][$ref] = [
                    ...$dataFrom,
                    'message' => $this->getDeprecationMessage($name, $reflectionFrom, $dataFrom, $module),
                ];
            }
            // Internal API is effectively removed.
            return true;
        }

        // API was and still is deprecated but hasn't been removed
        // Note we don't care about API that used to be deprecated but no longer is,
        // or which is deprecated in the new version but not the old.
        if ($type !== 'param' && $reflectionFrom->isDeprecated() && $reflectionTo->isDeprecated()) {
            $this->actionsToTake[$module][BreakingChangesComparer::ACTION_REMOVE][$type][$ref] = [
                ...$dataTo,
                'message' => 'This API is deprecated, but hasn\'t been removed.',
            ];
        }

        return false;
    }

    /**
     * Checks to see if the signature changed for an API (e.g. change of type or became `final`)
     */
    private function checkForSignatureChanges(
        Api $reflectionFrom,
        ?Api $reflectionTo,
        array $data,
        string $module
    ): void {
        $type = $this->getTypeFromReflection($reflectionFrom);
        $ref = $this->getRefFromReflection($reflectionFrom);
        $hintType = null;
        if (in_array($type, ['function', 'method'])) {
            $hintType = 'returnType';
        }
        // param not included because that gets tested in a special way in checkParam()
        if (in_array($type, ['property', 'const'])) {
            $hintType = 'type';
        }

        // Check for type changes
        if ($hintType !== null && $reflectionFrom->getType() !== $reflectionTo->getType()) {
            $this->breakingChanges[$module][$hintType][$type][$ref] = [
                ...$data,
                BreakingChangesComparer::FROM => $reflectionFrom->getType(),
                BreakingChangesComparer::TO => $reflectionTo->getType(),
            ];
        }

        $this->checkForVisibilityChanges($reflectionFrom, $reflectionTo, $data, $module);

        // Check for becoming final
        if (!$reflectionFrom->isFinal() && $reflectionTo->isFinal()) {
            $this->breakingChanges[$module]['final'][$type][$ref] = $data;
        }

        // Check for becoming abstract
        if (!$reflectionFrom->isAbstract() && $reflectionTo->isAbstract()) {
            $this->breakingChanges[$module]['abstract'][$type][$ref] = $data;
        }
    }

    /**
     * Checks to see if the visibility of the API has changed.
     * Note that changing between undefined and `public` doesn't count as a breaking change.
     */
    private function checkForVisibilityChanges(
        Api $reflectionFrom,
        ?Api $reflectionTo,
        array $data,
        string $module
    ): void {
        $visibilityFrom = $this->getVisibilityFromReflection($reflectionFrom);
        $visibilityTo = $this->getVisibilityFromReflection($reflectionTo);

        if ($visibilityFrom === $visibilityTo) {
            return;
        }

        // Nothing to public or vice versa isn't a breaking change in PHP 8.
        if ((!$visibilityFrom && $visibilityTo === 'public') || ($visibilityFrom === 'public' && !$visibilityFrom)) {
            return;
        }

        $type = $this->getTypeFromReflection($reflectionFrom);
        $ref = $this->getRefFromReflection($reflectionFrom);
        $this->breakingChanges[$module]['visibility'][$type][$ref] = [
            ...$data,
            BreakingChangesComparer::FROM => $visibilityFrom,
            BreakingChangesComparer::TO => $visibilityTo,
        ];
    }

    /**
     * Get the string deprecation message (excluding version number) if the API is deprecated.
     */
    private function getDeprecationMessage(string $name, Api $reflection, array $data, string $module): string
    {
        $type = $this->getTypeFromReflection($reflection);
        $ref = $this->getRefFromReflection($reflection);
        $notices = $reflection->getDeprecationNotices();

        // Params don't get deprecation messages, and anything that isn't deprecated obviously won't have a message.
        if ($type === 'param' || !$reflection->isDeprecated()) {
            return '';
        }

        // If there's no message at all, we need to add one.
        if (empty($notices)) {
            $this->actionsToTake[$module][BreakingChangesComparer::ACTION_FIX_DEPRECATION][$type][$ref] = [
                ...$data,
                'message' => 'The deprecation annotation is missing a message.',
            ];
            return '';
        }

        // There should only be one deprecation message.
        if (count($notices) > 1) {
            $this->actionsToTake[$module][BreakingChangesComparer::ACTION_FIX_DEPRECATION][$type][$ref] = [
                ...$data,
                'message' => 'There are multiple deprecation notices for this API.',
            ];
            return '';
        }

        $messageAsArray = preg_split('/\s+/', trim($notices[0]), -1, PREG_SPLIT_NO_EMPTY);
        if (!empty($messageAsArray) && preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/', $messageAsArray[0])) {
            array_shift($messageAsArray);
        } else {
            // If the first item in the array isn't a version number, the deprecation is malformed
            // We'll assume the message is present without a version number, though.
            $this->actionsToTake[$module][BreakingChangesComparer::ACTION_FIX_DEPRECATION][$type][$ref] = [
                ...$data,
                'message' => 'The version number for this deprecation notice is missing or malformed. Should be in the form "1.2.0".',
            ];
        }

        if (empty($messageAsArray)) {
            $this->actionsToTake[$module][BreakingChangesComparer::ACTION_FIX_DEPRECATION][$type][$ref] = [
                ...$data,
                'message' => 'The deprecation annotation is missing a message.',
            ];
            return '';
        }

        return implode(' ', $messageAsArray);
    }

    /**
     * Get the visibility of the API this reflection represents.
     */
    private function getVisibilityFromReflection(Api $reflection): string
    {
        return $reflection->getVisibility();
    }

    /**
     * Get a "type" reference for the API this reflection represents.
     */
    private function getTypeFromReflection(Api $reflection): string
    {
        return match (true) {
            $reflection instanceof ClassLikeApi => 'class',
            $reflection instanceof ParameterApi => 'param',
            $reflection instanceof MethodApi => 'method',
            // Config copied from an extension is always config, even if the class isn't configurable.
            $reflection instanceof PropertyApi => $reflection->getExtensionClass() !== null || $this->propertyIsConfig($reflection) ? 'config' : 'property',
            $reflection instanceof ConstantApi, $reflection instanceof GlobalConstantApi => 'const',
            $reflection instanceof EnumCaseApi => 'case',
            $reflection instanceof FunctionApi => 'function',
            default => throw new InvalidArgumentException('Unexpected reflection type: ' . get_class($reflection)),
        };
    }

    /**
     * Get a unique reference for the API this reflection represents to avoid collisions in array keys.
     */
    private function getRefFromReflection(Api $reflection): string
    {
        $baseName = $reflection->getName();
        if ($reflection instanceof ClassLikeApi) {
            return $baseName;
        }

        if ($reflection instanceof FunctionApi) {
            return "{$baseName}()";
        }

        if ($reflection instanceof GlobalConstantApi) {
            return $baseName;
        }

        $baseName = match (true) {
            $reflection instanceof MethodApi => "::{$baseName}()",
            $reflection instanceof PropertyApi => "->{$baseName}",
            $reflection instanceof ConstantApi, $reflection instanceof EnumCaseApi => "::{$baseName}",
            $reflection instanceof ParameterApi => "\${$baseName}",
            default => throw new InvalidArgumentException('Unexpected reflection type: ' . get_class($reflection)),
        };

        if ($reflection instanceof ParameterApi) {
            $function = $reflection->getFunction();
            if ($this->apiExists($function)) {
                return $function->getName() . "({$baseName})";
            }
            // If there was no function there should be a method
            $method = $reflection->getMethod();
            if ($method) {
                return rtrim($this->getRefFromReflection($method), ')') . "({$baseName})";
            }
            // In the off chance there's no method, just use the base name alone.
            return $baseName;
        }

        return $reflection->getClass()->getName() . $baseName;
    }

    /**
     * Gets the packagist name for the module the file lives in.
     * @throws LogicException if the module name can't be found.
     */
    private function getModuleForFile(string $filePath): string
    {
        $regexPrefix = '#' . CloneCommand::DIR_CLONE. '/(?:' . BreakingChangesComparer::FROM . '|' . BreakingChangesComparer::TO . ')';
        // Code in app/ can come from any recipe. Report it under one pseudo-module instead of finding its recipe.
        if (preg_match($regexPrefix . '/app/#', $filePath)) {
            return 'app/ dir (from one of the recipes)';
        }
        // Find the module name based on the vendor dir
        $regex = $regexPrefix . '/vendor/([^/]+/[^/]+)/#';
        if (!preg_match($regex, $filePath, $matches)) {
            throw new LogicException("There is no module name identifiable in the path '$filePath'");
        }
        return $matches[1];
    }

    /**
     * Check if API represented by this reflection actually exists
     */
    private function apiExists(?Api $reflection): bool
    {
        if (!$reflection) {
            return false;
        }

        if ($reflection->getFile() === null) {
            return false;
        }

        return true;
    }

    /**
     * Check if a property is configuration
     */
    private function propertyIsConfig(?PropertyApi $property): bool
    {
        if (!$property) {
            return false;
        }
        // Configuration can be in extensions even though they don't use the Configurable trait
        $class = $property->getClass();
        if (!$this->instanceOf($class, 'SilverStripe\Core\Extension') && !$this->hasTrait($class, 'SilverStripe\Core\Config\Configurable')) {
            return false;
        }
        return $property->getVisibility() === 'private' && $property->isStatic();
    }

    private function instanceOf(?ClassLikeApi $class, string $instanceOf): bool
    {
        if (!$class) {
            return false;
        }
        $hierarchy = [$class, ...$class->getParents()];
        foreach ($hierarchy as $candidate) {
            if ($candidate->getName() === $instanceOf) {
                return true;
            }
        }
        // The last parent might not be in the code base (e.g. the class it extends is in an unsupported module).
        return end($hierarchy)->getParentName() === $instanceOf;
    }

    private function hasTrait(?ClassLikeApi $class, string $traitName): bool
    {
        if (!$class) {
            return false;
        }
        foreach ($class->getTraits(true) as $trait) {
            if ($trait->getName() === $traitName) {
                return true;
            }
        }
        return false;
    }
}
