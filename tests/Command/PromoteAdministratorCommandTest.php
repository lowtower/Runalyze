<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\PromoteAdministratorCommand;
use App\Component\Account\UserRole;
use App\Entity\AccountAccessEvent;
use App\Repository\AccountAccessEventRepository;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[Group('requiresKernel')]
#[Group('requiresClient')]
#[Group('requiresDoctrine')]
final class PromoteAdministratorCommandTest extends AbstractFixturesAwareWebTestCase
{
    public function testRejectsUnknownUsername(): void
    {
        $tester = $this->tester();
        $this->assertSame(Command::FAILURE, $tester->execute([
            'username' => 'missing',
        ]));
        $this->assertStringContainsString('Choose an existing activated account.', $tester->getDisplay());
    }

    public function testRejectsInactiveAndSuspendedAccounts(): void
    {
        $account = $this->getEmptyAccount()->setActivationHash('pending');
        $this->getEntityManager()->flush();
        $tester = $this->tester();
        $this->assertSame(Command::FAILURE, $tester->execute([
            'username' => $account->getUsername(),
        ]));

        $account = $this->getEmptyAccount()->setActivationHash(null)->setSuspended(true);
        $this->getEntityManager()->flush();
        $this->assertSame(Command::FAILURE, $tester->execute([
            'username' => $account->getUsername(),
        ]));
        $this->assertSame(UserRole::User, $this->getEmptyAccount()->getRole());
        $this->assertSame([], self::getContainer()->get(AccountAccessEventRepository::class)->findLatestForAccount($account->requireId()));
    }

    public function testPromotesActivatedUserWithoutAnAdministratorAndRecordsOneEvent(): void
    {
        $account = $this->getEmptyAccount();
        $tester = $this->tester();
        $this->assertSame(Command::SUCCESS, $tester->execute([
            'username' => $account->getUsername(),
        ]));
        $this->assertSame(UserRole::Admin, $this->getEmptyAccount()->getRole());
        $this->assertStringContainsString('The account has administrator rights.', $tester->getDisplay());

        $this->assertSame(Command::SUCCESS, $tester->execute([
            'username' => $account->getUsername(),
        ]));
        $this->getEntityManager()->clear();
        $events = self::getContainer()->get(AccountAccessEventRepository::class)->findLatestForAccount($account->requireId());
        $this->assertSame([AccountAccessEvent::ACTION_PROMOTED], array_column($events, 'action'));
        $this->assertSame([AccountAccessEvent::ACTOR_OPERATOR], array_column($events, 'actorId'));
        $this->assertSame([null], array_column($events, 'actorName'));
    }

    private function tester(): CommandTester
    {
        return new CommandTester(self::getContainer()->get(PromoteAdministratorCommand::class));
    }
}
