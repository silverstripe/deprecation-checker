<?php

namespace SilverStripe\DeprecationChecker\Tests\Command;

use PHPUnit\Framework\TestCase;
use SilverStripe\DeprecationChecker\Command\GenerateCommand;
use SilverStripe\DeprecationChecker\Command\PrintActionsCommand;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

class PrintActionsCommandTest extends TestCase
{
    private string $dataDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dataDir = sys_get_temp_dir() . '/deprecation-checker-' . bin2hex(random_bytes(6));
        mkdir(Path::join($this->dataDir, GenerateCommand::DIR_OUTPUT), 0777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dataDir);
        parent::tearDown();
    }

    public function testPrintsEnumCasesAndGlobalConstants(): void
    {
        $message = 'This API was removed, but hasn\'t been deprecated.';
        $actions = [
            'some-org/module1' => [
                'deprecate' => [
                    'case' => [
                        'Ns\Status::Gone' => [
                            'name' => 'Gone',
                            'class' => 'Ns\Status',
                            'apiType' => 'enum case',
                            'message' => $message,
                        ],
                    ],
                    'const' => [
                        'Ns\GLOBAL_CONST' => [
                            'name' => 'Ns\GLOBAL_CONST',
                            'class' => null,
                            'apiType' => 'constant',
                            'message' => $message,
                        ],
                        'Ns\Other::CLASS_CONST' => [
                            'name' => 'CLASS_CONST',
                            'class' => 'Ns\Other',
                            'apiType' => 'constant',
                            'message' => $message,
                        ],
                    ],
                ],
            ],
        ];
        file_put_contents(
            Path::join($this->dataDir, GenerateCommand::DIR_OUTPUT, GenerateCommand::FILE_ACTIONS),
            json_encode($actions)
        );

        $tester = new CommandTester(new PrintActionsCommand());
        $tester->execute(['--dir' => $this->dataDir]);

        $this->assertSame(0, $tester->getStatusCode());
        $display = $tester->getDisplay();
        $this->assertStringContainsString('- `Ns\Status::Gone` enum case', $display);
        $this->assertStringContainsString('- `Ns\GLOBAL_CONST` constant', $display);
        $this->assertStringContainsString('- `Ns\Other::CLASS_CONST` constant', $display);
    }
}
