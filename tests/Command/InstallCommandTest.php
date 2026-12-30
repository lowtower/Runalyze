<?php

declare(strict_types=1);

namespace App\Tests\Command;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[Group('requiresKernel')]
final class InstallCommandTest extends KernelTestCase
{
    private function tester(): CommandTester
    {
        return new CommandTester(new Application(self::bootKernel())->get('runalyze:install'));
    }

    /**
     * @param array<string, string|list<string>> $input
     */
    #[DataProvider('invalidOptions')]
    public function testInvalidOptionsStopBeforeInstallation(array $input): void
    {
        $tester = $this->tester();
        $this->assertSame(Command::INVALID, $tester->execute($input, [
            'interactive' => false,
        ]));
        $this->assertStringNotContainsString('successfully installed', $tester->getDisplay());
    }

    /**
     * @return iterable<string, array{array<string, string|list<string>>}>
     */
    public static function invalidOptions(): iterable
    {
        yield 'missing credentials' => [[]];
        yield 'partial credentials' => [[
            '--username' => 'admin',
        ]];
        yield 'unknown step' => [[
            '--skip' => ['databse'],
        ]];
        yield 'credentials with skipped database' => [[
            '--skip' => ['database'],
            '--username' => 'admin',
        ]];
        yield 'credentials with skipped administrator' => [[
            '--skip' => ['admin'],
            '--email' => 'admin@example.org',
        ]];
    }

    #[WithEnvironmentVariable('SHELL_VERBOSITY', '-1')]
    public function testSkippedDatabaseOmitsDependentStepsAndOnlyAffectsOneRun(): void
    {
        $tester = $this->tester();
        $this->assertSame(Command::SUCCESS, $tester->execute([
            '--skip' => ['check', 'database', 'filesystem'],
            '--dry-run' => true,
        ]));
        $this->assertStringContainsString('Preview', $tester->getDisplay());
        $this->assertStringNotContainsString('Messenger', $tester->getDisplay());
        $this->assertStringNotContainsString('administrator', $tester->getDisplay());

        $this->assertSame(Command::INVALID, $tester->execute([], [
            'interactive' => false,
        ]));
    }

    public function testInteractivePasswordConfirmationMustMatch(): void
    {
        $tester = $this->tester();
        $tester->setInputs(['first-admin', 'admin@example.org', 'fixture-password', 'another-password']);
        $this->assertSame(Command::INVALID, $tester->execute([], [
            'interactive' => true,
        ]));
        $this->assertStringContainsString('Passwords do not match', $tester->getDisplay());
        $this->assertStringNotContainsString('fixture-password', $tester->getDisplay());
        $this->assertStringNotContainsString('another-password', $tester->getDisplay());
    }
}
