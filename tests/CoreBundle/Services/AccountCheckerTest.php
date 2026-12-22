<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Services\AccountChecker;
use Symfony\Component\Security\Core\Exception\DisabledException;
use Symfony\Component\Security\Core\User\UserInterface;

#[Group('default')]
final class AccountCheckerTest extends TestCase
{
    private AccountChecker $checker;

    protected function setUp(): void
    {
        $this->checker = new AccountChecker();
    }

    #[\PHPUnit\Framework\Attributes\DoesNotPerformAssertions]
    public function testCheckPreAuthAllowsAccountWithoutActivationHash(): void
    {
        $account = new Account(1_700_000_000);

        $this->checker->checkPreAuth($account);
    }

    #[\PHPUnit\Framework\Attributes\DoesNotPerformAssertions]
    public function testCheckPreAuthAllowsAccountWithClearedActivationHash(): void
    {
        $account = new Account(1_700_000_000);
        $account->setNewActivationHash();
        $account->removeActivationHash();

        $this->checker->checkPreAuth($account);
    }

    public function testCheckPreAuthThrowsDisabledExceptionForAccountWithActivationHash(): void
    {
        $account = new Account(1_700_000_000);
        $account->setNewActivationHash();

        $this->expectException(DisabledException::class);
        $this->expectExceptionMessageIsOrContains('Your account has not been activated yet.');

        $this->checker->checkPreAuth($account);
    }

    public function testCheckPreAuthThrowsDisabledExceptionForSuspendedAccount(): void
    {
        $account = (new Account(1_700_000_000))->setSuspended(true);

        $this->expectException(DisabledException::class);
        $this->expectExceptionMessageIsOrContains('Your account has been suspended.');

        $this->checker->checkPreAuth($account);
    }

    public function testCheckPreAuthDoesNothingForNonAccountUserImplementations(): void
    {
        $user = $this->createStub(UserInterface::class);

        $this->checker->checkPreAuth($user);

        $this->addToAssertionCount(1); // no exception was thrown
    }

    public function testCheckPostAuthRejectsAnAccountWithoutAnId(): void
    {
        $this->expectException(DisabledException::class);

        $this->checker->checkPostAuth(new Account(1_700_000_000));
    }

    public function testCheckPostAuthAcceptsPersistedAccountsIncludingIdZero(): void
    {
        foreach ([0, 1] as $id) {
            $account = $this->createMock(Account::class);
            $account->expects($this->once())->method('getId')->willReturn($id);
            $this->checker->checkPostAuth($account);
        }
    }
}
