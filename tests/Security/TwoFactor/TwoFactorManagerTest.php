<?php

declare(strict_types=1);

namespace App\Tests\Security\TwoFactor;

use App\Command\DisableTwoFactorCommand;
use App\Component\Account\AccountAccessManager;
use App\Component\Account\UserRole;
use App\Entity\Account;
use App\Entity\AccountAccessEvent;
use App\Entity\AccountTwoFactor;
use App\Repository\AccountAccessEventRepository;
use App\Repository\AccountRepository;
use App\Security\TwoFactor\RecoveryCodes;
use App\Security\TwoFactor\SecretCipher;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[Group('requiresKernel')]
#[Group('requiresClient')]
#[Group('requiresDoctrine')]
final class TwoFactorManagerTest extends AbstractFixturesAwareWebTestCase
{
    use EnablesTwoFactorTrait;

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->account = $this->getDefaultAccount();
    }

    public function testInvalidCodeDoesNotEnableTwoFactorAuthentication(): void
    {
        $this->assertNull($this->twoFactorManager()->enable($this->account, self::TWO_FACTOR_SECRET, '000000'));
        $this->assertFalse($this->twoFactorManager()->isEnabledFor($this->account));
        $this->assertSame(0, $this->twoFactorManager()->countRecoveryCodes($this->account));
    }

    public function testEnablingStoresNeitherSecretNorRecoveryCodesInPlainText(): void
    {
        $recoveryCodes = $this->enableTwoFactor($this->account);

        $row = $this->getEntityManager()
            ->getConnection()
            ->fetchAssociative('SELECT * FROM ' . $this->tableOf(AccountTwoFactor::class) . ' WHERE account_id = ?', [$this->account->getId()]);

        $this->assertIsArray($row);
        $this->assertCount(RecoveryCodes::NUMBER_OF_CODES, $recoveryCodes);
        $stored = implode(' ', array_map(strval(...), $row));
        $this->assertStringNotContainsString(self::TWO_FACTOR_SECRET, $stored);
        $this->assertStringNotContainsString($recoveryCodes[0], $stored);
        $this->assertStringNotContainsString(str_replace('-', '', $recoveryCodes[0]), $stored);
    }

    public function testEnablingTwiceKeepsTheFirstSecret(): void
    {
        $this->enableTwoFactor($this->account);

        $this->assertNull($this->twoFactorManager()->enable($this->account, self::TWO_FACTOR_SECRET, $this->currentCode()));
        $this->assertTrue($this->twoFactorManager()->verify($this->account, $this->currentCode()));
    }

    public function testEnablingOnlyAffectsTheGivenAccount(): void
    {
        $this->enableTwoFactor($this->account);

        $this->assertFalse($this->twoFactorManager()->isEnabledFor($this->getEmptyAccount()));
        $this->assertFalse($this->twoFactorManager()->verify($this->getEmptyAccount(), $this->currentCode()));
    }

    public function testCodeUsedForEnrolmentCannotBeUsedToLogIn(): void
    {
        $code = $this->currentCode();
        $this->enableTwoFactor($this->account);

        $this->assertFalse($this->twoFactorManager()->verify($this->account, $code));
    }

    public function testCodeIsAcceptedOnce(): void
    {
        $this->enableTwoFactor($this->account);
        $code = $this->currentCode();

        $this->assertTrue($this->twoFactorManager()->verify($this->account, substr($code, 0, 3) . ' ' . substr($code, 3)));
        $this->getEntityManager()->clear();
        $this->assertFalse($this->twoFactorManager()->verify($this->getDefaultAccount(), $code));

        $this->waitForNextCode();
        $this->assertTrue($this->twoFactorManager()->verify($this->getDefaultAccount(), $this->currentCode()));
    }

    public function testRecoveryCodeIsAcceptedOnce(): void
    {
        $recoveryCodes = $this->enableTwoFactor($this->account);

        $this->assertTrue($this->twoFactorManager()->verify($this->account, strtoupper($recoveryCodes[3])));
        $this->getEntityManager()->clear();

        $this->assertFalse($this->twoFactorManager()->verify($this->getDefaultAccount(), $recoveryCodes[3]));
        $this->assertSame(9, $this->twoFactorManager()->countRecoveryCodes($this->getDefaultAccount()));
        $this->assertTrue($this->twoFactorManager()->verify($this->getDefaultAccount(), $recoveryCodes[4]));
    }

    public function testRegeneratedRecoveryCodesReplaceTheOldOnes(): void
    {
        $oldCodes = $this->enableTwoFactor($this->account);

        $newCodes = $this->twoFactorManager()->regenerateRecoveryCodes($this->account);

        $this->assertNotNull($newCodes);
        $this->assertFalse($this->twoFactorManager()->verify($this->account, $oldCodes[0]));
        $this->assertTrue($this->twoFactorManager()->verify($this->account, $newCodes[0]));
    }

    public function testRecoveryCodesRequireEnabledTwoFactorAuthentication(): void
    {
        $this->assertNull($this->twoFactorManager()->regenerateRecoveryCodes($this->account));
    }

    public function testRecoveryCodesStillWorkAfterTheApplicationSecretHasBeenChanged(): void
    {
        $code = $this->currentCode();
        $recoveryCodes = RecoveryCodes::generate();
        $this->getEntityManager()->persist(new AccountTwoFactor(
            $this->account,
            new SecretCipher('previous-application-secret')->encrypt(self::TWO_FACTOR_SECRET, $this->account->requireId()),
            RecoveryCodes::hashAll($recoveryCodes),
            0,
            1234567890,
        ));
        $this->getEntityManager()->flush();

        $this->assertFalse($this->twoFactorManager()->verify($this->account, $code));
        $this->assertTrue($this->twoFactorManager()->verify($this->account, $recoveryCodes[0]));
    }

    public function testDeletingTheAccountDeletesItsSecondFactor(): void
    {
        $this->enableTwoFactor($this->account);

        $this->getEntityManager()
            ->getConnection()
            ->delete($this->tableOf(Account::class), [
                'id' => $this->account->getId(),
            ]);

        $this->assertSame(0, $this->getEntityManager()->getRepository(AccountTwoFactor::class)->count());
    }

    public function testOperatorCanDisableTwoFactorAuthentication(): void
    {
        $this->account->setRole(UserRole::Admin);
        $this->getEntityManager()->flush();
        $this->enableTwoFactor($this->account);
        $command = $this->createCommandTester();

        $this->assertSame(Command::SUCCESS, $command->execute([
            'username' => $this->account->getUsername(),
        ]));
        $this->assertStringContainsString('has been disabled', $command->getDisplay());
        $this->assertFalse($this->twoFactorManager()->isEnabledFor($this->account));

        $this->assertSame(Command::SUCCESS, $command->execute([
            'username' => $this->account->getUsername(),
        ]));
        $this->assertStringContainsString('was not enabled', $command->getDisplay());
        $events = self::getContainer()->get(AccountAccessEventRepository::class)->findLatestForAccount($this->account->requireId());
        $this->assertSame([AccountAccessEvent::ACTION_TWO_FACTOR_DISABLED], array_column($events, 'action'));
        $this->assertSame([AccountAccessEvent::ACTOR_OPERATOR], array_column($events, 'actorId'));
    }

    public function testOperatorIsToldAboutUnknownAccounts(): void
    {
        $command = $this->createCommandTester();

        $this->assertSame(Command::FAILURE, $command->execute([
            'username' => 'missing',
        ]));
        $this->assertStringContainsString('Choose an existing account.', $command->getDisplay());
    }

    /**
     * @param class-string $entityClass
     */
    private function tableOf(string $entityClass): string
    {
        return $this->getEntityManager()
            ->getClassMetadata($entityClass)
            ->getTableName();
    }

    private function createCommandTester(): CommandTester
    {
        return new CommandTester(new DisableTwoFactorCommand(
            self::getContainer()->get(AccountRepository::class),
            self::getContainer()->get(AccountAccessManager::class)
        ));
    }
}
