<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Command;

use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Command\DeleteExpiredNotificationsCommand;
use Runalyze\Bundle\CoreBundle\Repository\NotificationRepository;
use RuntimeException;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class DeleteExpiredNotificationsCommandTest extends TestCase
{
    private NotificationRepository&Stub $notificationRepository;

    protected function setUp(): void
    {
        $this->notificationRepository = $this->createStub(NotificationRepository::class);
    }

    private function createCommand(?NotificationRepository $notificationRepository = null): Command
    {
        $command = new DeleteExpiredNotificationsCommand($notificationRepository ?? $this->notificationRepository);
        $application = new Application();
        $application->addCommand($command->__invoke(...));

        return $application->get('runalyze:notifications:clear');
    }

    public function testCommandConfiguration(): void
    {
        $command = $this->createCommand();

        $this->assertSame('runalyze:notifications:clear', $command->getName());
        $this->assertSame('Delete all expired notifications', $command->getDescription());
    }

    public function testExecuteReportsNumberOfRemovedNotifications(): void
    {
        $notificationRepository = $this->createMock(NotificationRepository::class);
        $notificationRepository
            ->expects($this->once())
            ->method('removeExpiredNotifications')
            ->willReturn(3);

        $tester = new CommandTester($this->createCommand($notificationRepository));
        $exitCode = $tester->execute([]);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('3 notifications have been removed.', $tester->getDisplay());
    }

    public function testExecuteReportsZeroWhenNothingWasExpired(): void
    {
        $this->notificationRepository
            ->method('removeExpiredNotifications')
            ->willReturn(0);

        $tester = new CommandTester($this->createCommand());
        $exitCode = $tester->execute([]);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('0 notifications have been removed.', $tester->getDisplay());
    }

    public function testExecutePropagatesRepositoryFailure(): void
    {
        $this->notificationRepository
            ->method('removeExpiredNotifications')
            ->willThrowException(new RuntimeException('Cleanup failed.'));

        $tester = new CommandTester($this->createCommand());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Cleanup failed.');
        $tester->execute([]);
    }
}
