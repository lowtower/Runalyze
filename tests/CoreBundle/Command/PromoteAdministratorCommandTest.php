<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Command;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Command\PromoteAdministratorCommand;
use Runalyze\Bundle\CoreBundle\Component\Account\UserRole;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Repository\AccountRepository;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[Group('default')]
final class PromoteAdministratorCommandTest extends TestCase
{
    public function testRejectsUnknownUsername(): void
    {
        $accounts = $this->createMock(AccountRepository::class);
        $accounts->expects($this->once())
            ->method('findForUsername')
            ->with('missing')
            ->willReturn(null);
        $tester = new CommandTester(new PromoteAdministratorCommand($accounts));

        $exitCode = $tester->execute([
            'username' => 'missing',
        ]);

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('Choose an existing activated account.', $tester->getDisplay());
    }

    public function testRejectsInactiveAccount(): void
    {
        $account = (new Account(123))->setActivationHash('pending');
        $accounts = $this->createMock(AccountRepository::class);
        $accounts->expects($this->once())
            ->method('findForUsername')
            ->with('pending')
            ->willReturn($account);
        $accounts->expects($this->never())->method('save');
        $tester = new CommandTester(new PromoteAdministratorCommand($accounts));

        $exitCode = $tester->execute([
            'username' => 'pending',
        ]);

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('Choose an existing activated account.', $tester->getDisplay());
    }

    public function testPromotesActivatedUser(): void
    {
        $account = new Account(123);
        $accounts = $this->createMock(AccountRepository::class);
        $accounts->expects($this->once())
            ->method('findForUsername')
            ->with('runner')
            ->willReturn($account);
        $accounts->expects($this->once())
            ->method('save')
            ->with($account);
        $tester = new CommandTester(new PromoteAdministratorCommand($accounts));

        $exitCode = $tester->execute([
            'username' => 'runner',
        ]);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertSame(UserRole::Admin, $account->getRole());
        $this->assertStringContainsString('The account has administrator rights.', $tester->getDisplay());
    }

    public function testDoesNotSaveAnExistingAdministratorAgain(): void
    {
        $account = (new Account(123))->setRole(UserRole::Admin);
        $accounts = $this->createMock(AccountRepository::class);
        $accounts->expects($this->once())
            ->method('findForUsername')
            ->with('admin')
            ->willReturn($account);
        $accounts->expects($this->never())->method('save');
        $tester = new CommandTester(new PromoteAdministratorCommand($accounts));

        $exitCode = $tester->execute([
            'username' => 'admin',
        ]);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertStringContainsString('The account has administrator rights.', $tester->getDisplay());
    }
}
