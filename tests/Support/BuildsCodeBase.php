<?php

namespace SilverStripe\DeprecationChecker\Tests\Support;

use phpDocumentor\Reflection\File\LocalFile;
use phpDocumentor\Reflection\Php\Project;
use SilverStripe\DeprecationChecker\Parse\CodeBase;
use SilverStripe\DeprecationChecker\Parse\ProjectFactoryBuilder;

trait BuildsCodeBase
{
    /**
     * Parse every PHP file in a fixtures directory into a CodeBase.
     */
    private function buildCodeBase(string $dir): CodeBase
    {
        $files = glob($dir . '/*.php');
        sort($files);
        $factory = ProjectFactoryBuilder::create();
        $project = new Project('test');
        foreach ($files as $path) {
            foreach ($factory->create('test', [new LocalFile($path)])->getFiles() as $file) {
                $project->addFile($file);
            }
        }
        return new CodeBase($project);
    }

    /**
     * Parse PHP source code into a CodeBase.
     */
    private function buildFromSource(string $source): CodeBase
    {
        $dir = sys_get_temp_dir() . '/deprecation-checker-' . bin2hex(random_bytes(6));
        mkdir($dir);
        file_put_contents($dir . '/Source.php', $source);
        try {
            return $this->buildCodeBase($dir);
        } finally {
            unlink($dir . '/Source.php');
            rmdir($dir);
        }
    }
}
