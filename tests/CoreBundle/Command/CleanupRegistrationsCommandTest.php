<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Command;

use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Command\CleanupRegistrationsCommand;
use Runalyze\Bundle\CoreBundle\Repository\AccountRepository;
use RuntimeException;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class CleanupRegistrationsCommandTest extends TestCase
{
    private AccountRepository&Stub $accountRepository;

    protected function setUp(): void
    {
        $this->accountRepository = $this->createStub(AccountRepository::class);
    }

    private function createCommand(?AccountRepository $accountRepository = null): Command
    {
        $command = new CleanupRegistrationsCommand($accountRepository ?? $this->accountRepository);
        $application = new Application();
        $application->addCommand($command->__invoke(...));

        return $application->get('runalyze:cleanup:registrations');
    }

    public function testCommandConfiguration(): void
    {
        $command = $this->createCommand();

        $this->assertSame('runalyze:cleanup:registrations', $command->getName());
        $this->assertSame('Delete not activated account (default: older than 7 days).', $command->getDescription());

        $definition = $command->getDefinition();

        $this->assertTrue($definition->hasArgument('days'));
        $this->assertFalse($definition->getArgument('days')->isRequired());
    }

    public function testExecuteUsesDefaultOfSevenDaysWhenArgumentOmitted(): void
    {
        $accountRepository = $this->createMock(AccountRepository::class);
        $accountRepository
            ->expects($this->once())
            ->method('deleteNotActivatedAccounts')
            ->with(7)
            ->willReturn([1, 2, 3]);

        $tester = new CommandTester($this->createCommand($accountRepository));
        $exitCode = $tester->execute([]);

        $this->assertSame(0, $exitCode);
        $display = $tester->getDisplay();
        $this->assertStringContainsString('Delete all not activated accounts older than 7 days', $display);
        $this->assertStringContainsString('3 deleted accounts', $display);
    }

    public function testExecuteUsesProvidedDaysArgument(): void
    {
        $accountRepository = $this->createMock(AccountRepository::class);
        $accountRepository
            ->expects($this->once())
            ->method('deleteNotActivatedAccounts')
            ->with(30)
            ->willReturn([1]);

        $tester = new CommandTester($this->createCommand($accountRepository));
        $exitCode = $tester->execute([
            'days' => '30',
        ]);

        $this->assertSame(0, $exitCode);
        $display = $tester->getDisplay();
        $this->assertStringContainsString('Delete all not activated accounts older than 30 days', $display);
        $this->assertStringContainsString('1 deleted accounts', $display);
    }

    public function testExecuteTreatsExplicitZeroDaysAsFalsyAndFallsBackToDefault(): void
    {
        $accountRepository = $this->createMock(AccountRepository::class);
        $accountRepository
            ->expects($this->once())
            ->method('deleteNotActivatedAccounts')
            ->with(7)
            ->willReturn([]);

        $tester = new CommandTester($this->createCommand($accountRepository));
        $exitCode = $tester->execute([
            'days' => '0',
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('Delete all not activated accounts older than 7 days', $tester->getDisplay());
    }

    public function testExecuteAcceptsPositiveRetentionWithLeadingZeros(): void
    {
        $repository = $this->createMock(AccountRepository::class);
        $repository
            ->expects($this->once())
            ->method('deleteNotActivatedAccounts')
            ->with(30)
            ->willReturn([]);

        $tester = new CommandTester($this->createCommand($repository));

        $this->assertSame(Command::SUCCESS, $tester->execute([
            'days' => '030',
        ]));
        $this->assertStringContainsString('Delete all not activated accounts older than 30 days', $tester->getDisplay());
    }

    public function testInvalidRetentionDoesNotDeleteAccounts(): void
    {
        $repository = $this->createMock(AccountRepository::class);
        $repository->expects($this->never())->method('deleteNotActivatedAccounts');

        foreach (['-1', '00', '0.0', '1.5', 'invalid', (string) PHP_INT_MAX] as $days) {
            $tester = new CommandTester($this->createCommand($repository));

            $this->assertSame(Command::INVALID, $tester->execute([
                'days' => $days,
            ]));
            $this->assertStringContainsString('Days must be a positive integer.', $tester->getDisplay());
        }
    }

    public function testExecuteReportsZeroDeletedAccountsWhenNoneMatch(): void
    {
        $this->accountRepository
            ->method('deleteNotActivatedAccounts')
            ->willReturn([]);

        $tester = new CommandTester($this->createCommand());
        $exitCode = $tester->execute([]);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('0 deleted accounts', $tester->getDisplay());
    }

    public function testExecuteAlwaysReturnsSuccessExitCode(): void
    {
        $this->accountRepository
            ->method('deleteNotActivatedAccounts')
            ->willReturn([1, 2]);

        $tester = new CommandTester($this->createCommand());
        $exitCode = $tester->execute([
            'days' => '14',
        ]);

        $this->assertSame(0, $exitCode);
    }

    public function testExecutePropagatesRepositoryFailure(): void
    {
        $this->accountRepository
            ->method('deleteNotActivatedAccounts')
            ->willThrowException(new RuntimeException('Cleanup failed.'));

        $tester = new CommandTester($this->createCommand());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Cleanup failed.');
        $tester->execute([]);
    }
}
