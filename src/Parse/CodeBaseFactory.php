<?php

namespace SilverStripe\DeprecationChecker\Parse;

use FilesystemIterator;
use phpDocumentor\Reflection\File\LocalFile;
use phpDocumentor\Reflection\Php\Project;
use PhpParser\Error as ParserError;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SilverStripe\DeprecationChecker\Command\CloneCommand;
use SplFileInfo;
use Symfony\Component\Filesystem\Path;
use Throwable;

/**
 * Builds a CodeBase from the cloned `app` directory and supported modules for a version.
 */
class CodeBaseFactory
{
    /**
     * @var list<string> Names of the packages to parse
     */
    private array $packages = ['app'];

    /**
     * @var ParseProblem[]
     */
    private array $problems = [];

    public function __construct(array $supportedModules, private readonly string $dataDir)
    {
        foreach ($supportedModules as $moduleData) {
            // Themes have no PHP and any PHP in recipes gets pulled into the project anyway.
            if ($moduleData['type'] === 'theme' || $moduleData['type'] === 'recipe') {
                continue;
            }
            $this->packages[] = $moduleData['packagist'];
        }
    }

    /**
     * Parse the code for a version (e.g. "from" or "to").
     * Files that can't be parsed are skipped and added to the problems.
     */
    public function create(string $version): CodeBase
    {
        $project = new Project($version);
        $reflectionFactory = ProjectFactoryBuilder::create();
        foreach ($this->findFiles($version) as $path) {
            // Parse one file at a time so a parse error in one file doesn't stop the rest.
            try {
                foreach ($reflectionFactory->create($version, [new LocalFile($path)])->getFiles() as $file) {
                    $project->addFile($file);
                }
            } catch (Throwable $e) {
                // Reflection wraps parser errors. Anything else is a bug, so don't hide it.
                $cause = $e instanceof ParserError ? $e : $e->getPrevious();
                if (!$cause instanceof ParserError) {
                    throw $e;
                }
                $line = $cause->getStartLine() > 0 ? $cause->getStartLine() : null;
                $this->problems[] = new ParseProblem($e->getMessage(), $path, $line);
            }
        }
        return new CodeBase($project);
    }

    /**
     * @return ParseProblem[] Problems from all calls to create()
     */
    public function getProblems(): array
    {
        return $this->problems;
    }

    /**
     * @return list<string>
     */
    private function findFiles(string $version): array
    {
        $paths = [];
        foreach ($this->packages as $package) {
            $packagePath = $this->getPackagePath($package, $version);
            if ($packagePath === null) {
                $this->problems[] = new ParseProblem("No path for $package in '$version'");
                continue;
            }
            foreach ($this->findPhpFiles($packagePath) as $path) {
                $paths[] = $path;
            }
        }
        sort($paths);
        return $paths;
    }

    /**
     * Find PHP files in a directory, skipping directories called "thirdparty" or "tests" at any depth.
     * Hidden files and directories are skipped too.
     *
     * @return list<string>
     */
    private function findPhpFiles(string $dir): array
    {
        $directories = new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS);
        $filtered = new RecursiveCallbackFilterIterator(
            $directories,
            function (SplFileInfo $current): bool {
                $name = $current->getFilename();
                if (str_starts_with($name, '.')) {
                    return false;
                }
                return !$current->isDir() || !in_array($name, ['thirdparty', 'tests'], true);
            }
        );
        $paths = [];
        foreach (new RecursiveIteratorIterator($filtered) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $paths[] = $file->getPathname();
            }
        }
        return $paths;
    }

    private function getPackagePath(string $package, string $version): ?string
    {
        $versionDir = Path::join($this->dataDir, CloneCommand::DIR_CLONE, $version);
        $path = $package === 'app' ? Path::join($versionDir, 'app') : realpath(Path::join($versionDir, 'vendor', $package));
        return $path !== false && is_dir($path) ? $path : null;
    }
}
