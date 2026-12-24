<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Console;

use PHPUnit\Framework\Attributes\Group;
use Runalyze\Bundle\CoreBundle\Console\ConsoleCommandRunner;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\BufferedOutput;

#[Group('requiresKernel')]
final class ConsoleCommandRunnerTest extends KernelTestCase
{
    public function testCommandOutputStaysVisibleWhenAnEarlierCommandLeftQuietVerbosity(): void
    {
        $previous = $_ENV['SHELL_VERBOSITY'] ?? null;
        $_ENV['SHELL_VERBOSITY'] = '-1';
        $input = new StringInput('list runalyze');
        $output = new BufferedOutput();

        try {
            $exitCode = self::getContainer()->get(ConsoleCommandRunner::class)->run($input, $output);

            $this->assertSame(Command::SUCCESS, $exitCode);
            $this->assertStringContainsString('runalyze:install:admin', $output->fetch());
            $this->assertFalse($input->isInteractive());
            $this->assertSame('-1', $_ENV['SHELL_VERBOSITY']);
        } finally {
            if ($previous === null) {
                unset($_ENV['SHELL_VERBOSITY']);
            } else {
                $_ENV['SHELL_VERBOSITY'] = $previous;
            }
        }
    }

    public function testCommandRunsWithoutLeavingVerbosityBehind(): void
    {
        $previous = $_ENV['SHELL_VERBOSITY'] ?? null;
        unset($_ENV['SHELL_VERBOSITY']);

        try {
            self::getContainer()->get(ConsoleCommandRunner::class)->run(new StringInput('list -q'), new BufferedOutput());

            $this->assertArrayNotHasKey('SHELL_VERBOSITY', $_ENV);
        } finally {
            if ($previous !== null) {
                $_ENV['SHELL_VERBOSITY'] = $previous;
            }
        }
    }
}
