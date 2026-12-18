<?php

namespace SilverStripe\DeprecationChecker\Parse;

use phpDocumentor\Reflection\Php\Class_;
use phpDocumentor\Reflection\Php\Constant;
use phpDocumentor\Reflection\Php\Enum_;
use phpDocumentor\Reflection\Php\Function_;
use phpDocumentor\Reflection\Php\Interface_;
use phpDocumentor\Reflection\Php\Project;
use phpDocumentor\Reflection\Php\Trait_;
use SilverStripe\DeprecationChecker\Model\ClassLikeApi;
use SilverStripe\DeprecationChecker\Model\FunctionApi;
use SilverStripe\DeprecationChecker\Model\GlobalConstantApi;

/**
 * The classes, interfaces, traits, enums, functions, and global constants of one version of the code, linked together.
 * Lookups of class-likes and functions are case-insensitive, because PHP class and function names are.
 * Lookups of constants are case-sensitive, because PHP constant names are.
 * Model objects are built when first needed, so the same element always gives the same object.
 */
class CodeBase
{
    /** @var array<string, array{element: Class_|Interface_|Trait_|Enum_, file: string}> Keyed by lowercase FQCN */
    private array $classLikeElements = [];

    /** @var array<string, array{element: Function_, file: string}> Keyed by lowercase name */
    private array $functionElements = [];

    /** @var array<string, array{element: Constant, file: string}> Keyed by name */
    private array $constantElements = [];

    /** @var array<string, ClassLikeApi> */
    private array $classLikes = [];

    /** @var array<string, FunctionApi> */
    private array $functions = [];

    /** @var array<string, GlobalConstantApi> */
    private array $constants = [];

    public function __construct(Project $project)
    {
        foreach ($project->getFiles() as $file) {
            $path = $file->getPath();
            // Reflection elements don't know which file they are in, so record it here.
            foreach ([...$file->getClasses(), ...$file->getInterfaces(), ...$file->getTraits(), ...$file->getEnums()] as $element) {
                $this->classLikeElements[$this->normalise((string) $element->getFqsen())] = ['element' => $element, 'file' => $path];
            }
            foreach ($file->getFunctions() as $function) {
                $key = $this->normalise(substr((string) $function->getFqsen(), 0, -2));
                $this->functionElements[$key] = ['element' => $function, 'file' => $path];
            }
            foreach ($file->getConstants() as $constant) {
                $name = ltrim((string) $constant->getFqsen(), '\\');
                $this->constantElements[$name] = ['element' => $constant, 'file' => $path];
            }
        }
    }

    /**
     * Get all classes, interfaces, traits, and enums keyed by FQCN.
     *
     * @return array<string, ClassLikeApi>
     */
    public function getClassLikes(): array
    {
        $classLikes = [];
        foreach (array_keys($this->classLikeElements) as $key) {
            $classLike = $this->getClass($key);
            $classLikes[$classLike->getName()] = $classLike;
        }
        return $classLikes;
    }

    /**
     * Get a class, interface, trait, or enum by FQCN.
     */
    public function getClass(string $fqcn): ?ClassLikeApi
    {
        $key = $this->normalise($fqcn);
        if (!isset($this->classLikeElements[$key])) {
            return null;
        }
        $this->classLikes[$key] ??= new ClassLikeApi(
            $this,
            $this->classLikeElements[$key]['element'],
            $this->classLikeElements[$key]['file'],
        );
        return $this->classLikes[$key];
    }

    /**
     * Get all functions keyed by fully qualified name.
     *
     * @return array<string, FunctionApi>
     */
    public function getFunctions(): array
    {
        $functions = [];
        foreach (array_keys($this->functionElements) as $key) {
            $function = $this->getFunction($key);
            $functions[$function->getName()] = $function;
        }
        return $functions;
    }

    /**
     * Get a function by fully qualified name.
     */
    public function getFunction(string $name): ?FunctionApi
    {
        $key = $this->normalise($name);
        if (!isset($this->functionElements[$key])) {
            return null;
        }
        $this->functions[$key] ??= new FunctionApi(
            $this->functionElements[$key]['element'],
            $this->functionElements[$key]['file'],
        );
        return $this->functions[$key];
    }

    /**
     * Get all global constants keyed by fully qualified name.
     *
     * @return array<string, GlobalConstantApi>
     */
    public function getConstants(): array
    {
        $constants = [];
        foreach (array_keys($this->constantElements) as $name) {
            $constants[$name] = $this->getConstant($name);
        }
        return $constants;
    }

    /**
     * Get a global constant by fully qualified name. The lookup is case-sensitive.
     */
    public function getConstant(string $name): ?GlobalConstantApi
    {
        $name = ltrim($name, '\\');
        if (!isset($this->constantElements[$name])) {
            return null;
        }
        $this->constants[$name] ??= new GlobalConstantApi(
            $this->constantElements[$name]['element'],
            $this->constantElements[$name]['file'],
        );
        return $this->constants[$name];
    }

    private function normalise(string $name): string
    {
        return strtolower(ltrim($name, '\\'));
    }
}
