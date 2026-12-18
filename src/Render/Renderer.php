<?php

namespace SilverStripe\DeprecationChecker\Render;

use InvalidArgumentException;
use LogicException;
use SilverStripe\DeprecationChecker\Compare\BreakingChangesComparer;
use SilverStripe\DeprecationChecker\Model\ClassLikeApi;
use SilverStripe\DeprecationChecker\Parse\CodeBase;
use Symfony\Component\Filesystem\Path;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * Renderer that takes API breaking changes and renders a twig template.
 */
class Renderer
{
    public const string DIR_CACHE = 'cache/twig';

    private array $metaDataFrom;

    private array $metaDataTo;

    private CodeBase $codeBase;

    public function __construct(array $metaDataFrom, array $metaDataTo, CodeBase $codeBase)
    {
        $this->metaDataFrom = $metaDataFrom;
        $this->metaDataTo = $metaDataTo;
        $this->codeBase = $codeBase;
    }

    /**
     * Render the changelog chunk for these API breaking changes
     */
    public function render(array $breakingApiChanges, string $baseDir, string $filePath): void
    {
        $data = [
            'fromVersion' => $this->metaDataFrom['branch'],
            'toVersion' => $this->metaDataTo['branch'],
            'apiChanges' => $this->getFormattedApiChanges($breakingApiChanges),
        ];
        $loader = new FilesystemLoader(Path::join(__DIR__, '../../templates'));
        $cacheDir = Path::join($baseDir, Renderer::DIR_CACHE);
        $twig = new Environment($loader, ['cache' => $cacheDir, 'auto_reload' => true, 'autoescape' => false]);
        $content = $twig->render('changelog.md.twig', $data);
        file_put_contents($filePath, $content);
    }

    /**
     * Get the API breaking changes in a format that's ready to be used in the template.
     * This includes flattening the list, creating human-readable messages, and sorting the list.
     */
    private function getFormattedApiChanges(array $breakingApiChanges): array
    {
        $sortedChanges = [];
        // Set the order for different API types to display
        $apiTypeOrder = [
            'class' => [],
            'method' => [],
            'db' => [],
            'fixed_fields' => [],
            'has_one' => [],
            'has_many' => [],
            'many_many' => [],
            'belongs_to' => [],
            'belongs_many_many' => [],
            'config' => [],
            'property' => [],
            'const' => [],
            'case' => [],
            'function' => [],
            'param' => [],
        ];
        foreach ($breakingApiChanges as $module => $moduleChanges) {
            // Set the order for different change types to display
            $sortedChanges[$module] = [
                'removed' => $apiTypeOrder,
                'internal' => $apiTypeOrder,
                'visibility' => $apiTypeOrder,
                'writeVisibility' => $apiTypeOrder,
                'returnType' => $apiTypeOrder,
                'type' => $apiTypeOrder,
                'backingType' => $apiTypeOrder,
                'extends' => $apiTypeOrder,
                'implements' => $apiTypeOrder,
                'renamed' => [], // params only
                'new' => [], // params only
                'static' => $apiTypeOrder,
                'abstract' => $apiTypeOrder,
                'final' => $apiTypeOrder,
                'returnByRef' => $apiTypeOrder,
                'passByRef' => [], // params only
                'readonly' => $apiTypeOrder,
                'variadic' => [], // params only
                'default-array' => [], // properties only
                'default' => $apiTypeOrder,
                'value' => $apiTypeOrder,
                'multirelational' => [], // has_one only
                'through' =>  [], // many_many only
                'through-data' =>  [], // many_many only
            ];
            foreach ($moduleChanges as $changeType => $typeChanges) {
                foreach ($typeChanges as $apiType => $apiChanges) {
                    foreach ($apiChanges as $apiRef => $apiData) {
                        $message = $this->getMessageForChange($changeType, $apiType, $apiData);
                        $sortedChanges[$module][$changeType][$apiType][$apiRef] = $message;
                    }
                    // asort over ksort because we want the FQCN of the API to be the sort order, not just e.g. the method name on its own.
                    asort($sortedChanges[$module][$changeType][$apiType]);
                }
            }
        }
        ksort($sortedChanges);
        // Now that everything's in the right order, flatted down so we have one array of messages per module.
        $formattedChanges = [];
        foreach ($sortedChanges as $module => $moduleChanges) {
            foreach ($moduleChanges as $typeChanges) {
                foreach ($typeChanges as $apiChanges) {
                    foreach ($apiChanges as $message) {
                        $formattedChanges[$module][] = $message;
                    }
                }
            }
        }
        return $formattedChanges;
    }

    /**
     * For a given change, get the message that will be displayed in the changelog.
     */
    private function getMessageForChange(string $changeType, string $apiType, array $apiData): string
    {
        $apiTypeForMessage = $apiData['apiType'];
        $apiReference = $this->getApiReference($apiType, $apiData, $changeType);
        $deprecationMessage = $apiData['message'] ?? null;
        $from = $this->normaliseChangedValue(
            $apiData[BreakingChangesComparer::FROM] ?? null,
            $changeType,
            $apiType
        );
        $to = $this->normaliseChangedValue(
            $apiData[BreakingChangesComparer::TO] ?? null,
            $changeType,
            $apiType
        );
        $ancestor = $this->normaliseChangedValue($apiData['ancestor'] ?? null, $changeType, $apiType);
        $overriddenOrSubclassed = $apiType === 'class' ? 'subclassed' : 'overridden';

        $losesInterfaces = '';
        if (!empty($apiData['losesInterfaces'])) {
            $ancestorKind = $changeType === 'extends' ? 'class' : 'interface';
            $losesInterfaces = ". This includes interfaces inherited through that $ancestorKind";
        }

        // Make the message
        $message = match ($changeType) {
            'abstract' => ucfirst($apiTypeForMessage) . " $apiReference is now abstract",
            'internal' => ucfirst($apiTypeForMessage) . " $apiReference is now internal and should not be used",
            'backingType' => "Changed backing type for $apiTypeForMessage $apiReference from $from to $to",
            'default' => "Changed default value for $apiTypeForMessage $apiReference from $from to $to",
            'default-array' => "Changed default value for $apiTypeForMessage $apiReference - array values have changed",
            'extends' => ucfirst($apiTypeForMessage) . " $apiReference no longer extends $ancestor" . $losesInterfaces,
            'final' => ucfirst($apiTypeForMessage) . " $apiReference is now final and cannot be $overriddenOrSubclassed",
            'implements' => ucfirst($apiTypeForMessage) . " $apiReference no longer " . ($apiTypeForMessage === ClassLikeApi::KIND_INTERFACE ? 'extends' : 'implements') . " $ancestor" . $losesInterfaces,
            'multirelational' => ucfirst($apiTypeForMessage) . " $apiReference is " . ($apiData['isNow'] ? 'now' : 'no longer') . ' multi-relational',
            'new' => "Added new $apiTypeForMessage $apiReference",
            'passByRef' => ucfirst($apiTypeForMessage) . " $apiReference is " . ($apiData['isNow'] ? 'now' : 'no longer') . ' passed by reference',
            'readonly' => ucfirst($apiTypeForMessage) . " $apiReference is " . ($apiData['isNow'] ? 'now' : 'no longer') . ' read-only',
            'renamed' => "Renamed $apiTypeForMessage $apiReference to $to",
            'removed' => "Removed deprecated $apiTypeForMessage $apiReference",
            'returnByRef' => ucfirst($apiTypeForMessage) . " $apiReference " . ($apiData['isNow'] ? 'now' : 'no longer') . ' returns its value by reference',
            'returnType' => "Changed return type for $apiTypeForMessage $apiReference from $from to $to",
            'static' => ucfirst($apiTypeForMessage) . " $apiReference is " . ($apiData['isNow'] ? 'now' : 'no longer') . ' static',
            'through' => ucfirst($apiTypeForMessage) . " $apiReference " . ($apiData['isNow'] ? 'now' : 'no longer') . ' uses a "through" model',
            'through-data' => "The \"through\" data for $apiTypeForMessage $apiReference has changed",
            'type' => "Changed type of $apiTypeForMessage $apiReference from $from to $to",
            'value' => "Changed value for $apiTypeForMessage $apiReference from $from to $to",
            'variadic' => ucfirst($apiTypeForMessage) . " $apiReference is " . ($apiData['isNow'] ? 'now' : 'no longer') . ' variadic',
            'visibility' => "Changed visibility for $apiTypeForMessage $apiReference from $from to $to",
            'writeVisibility' => "Changed write visibility for $apiTypeForMessage $apiReference from $from to $to",
        };

        // Add deprecation message if appropriate and available
        if (($changeType === 'removed' || $changeType === 'internal') && $deprecationMessage) {
            // Tidy it up first and replace FQCN with API links
            $deprecationMessage = lcfirst(trim(preg_replace('/^(will be)/i', '', $deprecationMessage)));
            $deprecationMessage = preg_replace('/\v+/', ' ', $deprecationMessage);
            $deprecationMessage = preg_replace('/ in a future major release\.?$/i', '', $deprecationMessage);
            $deprecationMessage = $this->replaceClassWithApiLink($deprecationMessage);
            $message .= " - $deprecationMessage";
        }

        return $message;
    }

    /**
     * Given a message, convert all FQCN references into API links in the format used by docs.silverstripe.org.
     * For FQCN that aren't in the "to" version, surround with backticks if $backTickAsFallback is true.
     */
    private function replaceClassWithApiLink(string $message, bool $backTickAsFallback = true, bool $classLinkOnly = false): string
    {
        // Regex uses example from https://www.php.net/manual/en/language.oop5.basic.php#language.oop5.basic.class
        // Captures any FQCN-looking string, plus optional const/method/property/config tacked on the end.
        // A FQCN can also be followed by "()", for a function call or a "new" expression.
        // Note the quadrupal \\\\ is a regex match for a single \
        $apiRegex = '/(?<class>[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*\\\\[^\s`:."\'&|()-]+)(?:(?<rest>(?:\.|::|->)[a-zA-Z0-9_-]+(?:\(\))?)|(?<call>\(\)))?/';
        return preg_replace_callback(
            $apiRegex,
            function(array $match) use ($backTickAsFallback, $classLinkOnly) {
                $class = $match['class'];
                $classReflection = $this->codeBase->getClass($class);
                // If that class doesn't exist (e.g. a function, a symfony class or removed in new version),
                // just backtick the full reference.
                if (!$classReflection || $classReflection->getFile() === null) {
                    return $backTickAsFallback ? "`{$match[0]}`" : $match[0];
                }
                // Get the API reference
                $rest = $match['rest'] ?? null;
                $call = $match['call'] ?? '';

                if ($classLinkOnly) {
                    return $this->getApiReference('class', ['name' => $class]) . $rest . $call;
                }

                if ($rest) {
                    if (preg_match('/^::(.*)\(\)$/', $rest, $restMatch)) {
                        return $this->getApiReference('method', ['name' => $restMatch[1], 'class' => $class]);
                    } elseif (preg_match('/^::(.*)$/', $rest, $restMatch)) {
                        return $this->getApiReference('const', ['name' => $restMatch[1], 'class' => $class]);
                    } elseif (preg_match('/^.(.*)/', $rest, $restMatch)) {
                        return $this->getApiReference('config', ['name' => $restMatch[1], 'class' => $class]);
                    } elseif (preg_match('/^->(.*)/', $rest, $restMatch)) {
                        return $this->getApiReference('property', ['name' => $restMatch[1], 'class' => $class]);
                    } else {
                        throw new LogicException("Unexpected API reference in deprecation notice: '{$match[0]}'");
                    }
                }
                return $this->getApiReference('class', ['name' => $class]) . $call;
            },
            $message
        );
    }

    /**
     * Get a documentation markdown friendly string to reference a specific piece of API
     */
    private function getApiReference(string $apiType, array $apiData = [], string $changeType = ''): string
    {
        $apiName = $apiData['name'];
        if ($apiType === 'class') {
            if ($changeType === 'removed') {
                return "`{$apiName}`";
            }
            $shortName = $this->getShortClassName($apiName);
            return "[`{$shortName}`](api:{$apiName})";
        }
        if ($apiType === 'method') {
            $className = $apiData['class'];
            if ($changeType === 'removed') {
                return "`{$className}::{$apiName}()`";
            }
            $shortName = $this->getShortClassName($className);
            return "[`{$shortName}::{$apiName}()`](api:{$className}::{$apiName}())";
        }
        if ($apiType === 'property') {
            $className = $apiData['class'];
            if ($changeType === 'removed') {
                return "`{$className}->{$apiName}`";
            }
            $shortName = $this->getShortClassName($className);
            return "[`{$shortName}->{$apiName}`](api:{$className}->{$apiName})";
        }
        if ($apiType === 'config') {
            $className = $apiData['class'];
            if ($changeType === 'removed') {
                return "`{$className}.{$apiName}`";
            }
            $shortName = $this->getShortClassName($className);
            return "[`{$shortName}.{$apiName}`](api:{$className}->{$apiName})";
        }
        if ($apiType === 'const' && ($apiData['class'] ?? null) === null) {
            return "`{$apiName}`";
        }
        if ($apiType === 'const' || $apiType === 'case') {
            $className = $apiData['class'];
            if ($changeType === 'removed') {
                return "`{$className}::{$apiName}`";
            }
            $shortName = $this->getShortClassName($className);
            return "[`{$shortName}::{$apiName}`](api:{$className}::{$apiName})";
        }
        if ($apiType === 'function') {
            if ($changeType === 'removed') {
                return "`{$apiName}()`";
            }
            return "[`{$apiName}()`](api:{$apiName}())";
        }
        if ($apiType === 'param') {
            $function = $apiData['function'];
            if ($function) {
                $parent = $this->getApiReference('function', ['name' => $function]);
            } else {
                $parent = $this->getApiReference('method', ['name' => $apiData['method'], 'class' => $apiData['class']]);
            }
            return "`\$$apiName` in $parent";
        }
        if (in_array($apiType, BreakingChangesComparer::DB_AND_RELATION)) {
            $class = $this->getApiReference('class', ['name' => $apiData['class']]);
            return "`{$apiName}` in $class";
        }
        throw new InvalidArgumentException("Unexpected API type $apiType");
    }

    /**
     * Get the short (un-namespaced) name for a class.
     */
    private function getShortClassName(string $className): string
    {
        $parts = explode('\\', $className);
        return array_pop($parts);
    }

    /**
     * Normalise a value into a consistent representation for the changelog.
     */
    private function normaliseChangedValue(?string $value, string $changeType, string $apiType): string
    {
        if ($value && $changeType === 'renamed' && $apiType === 'param') {
            return "`\$$value`";
        }

        if ($value === null || $value === '') {
            // Depending on the type of change, the reference is different.
            return match ($changeType) {
                'type' => 'dynamic',
                'returnType' => 'dynamic',
                'visibility' => 'undefined',
                'default', 'backingType', 'value' => 'none',
                default => '',
            };
        }

        // Relations with dot syntax should NOT be treated as configuration properties.
        $classLinksOnly = in_array($apiType, BreakingChangesComparer::DB_AND_RELATION) && $changeType === 'type';
        // Get appropriate API links
        $valueWithLinks = $this->replaceClassWithApiLink($value, false, $classLinksOnly);

        // Wrap backticks around the text between API links. This works for union, intersection, and DNF types.
        // The links are captured, so they are at the odd indexes.
        $parts = preg_split('/(\[`[^`]+`\]\(api:[^\s()]+(?:\(\))?\))/', $valueWithLinks, -1, PREG_SPLIT_DELIM_CAPTURE);
        $normalised = '';
        foreach ($parts as $i => $part) {
            if ($i % 2 === 1) {
                $normalised .= $part;
            } elseif ($part !== '') {
                $normalised .= '`' . $part . '`';
            }
        }
        return $normalised;
    }
}
