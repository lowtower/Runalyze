<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Security\TwoFactor;

use PHPUnit\Framework\Attributes\Group;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Security\TwoFactor\ApiAccountChecker;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\Exception\DisabledException;
use Symfony\Component\Security\Core\User\InMemoryUser;

#[Group('requiresKernel')]
#[Group('requiresClient')]
#[Group('requiresDoctrine')]
final class ApiAccountCheckerTest extends AbstractFixturesAwareWebTestCase
{
    use EnablesTwoFactorTrait;

    public function testAccountsThatAreNotActivatedAreRejected(): void
    {
        $this->expectException(DisabledException::class);

        $this->checker()
            ->checkPreAuth($this->registerUniqueAccount(requiresActivation: true));
    }

    public function testAccountsThatAreNotPersistedAreRejected(): void
    {
        $this->expectException(DisabledException::class);

        $this->checker()
            ->checkPostAuth(new Account(1));
    }

    public function testAccountsWithTwoFactorAuthenticationAreRejected(): void
    {
        $account = $this->getDefaultAccount();
        $this->enableTwoFactor($account);

        $this->expectException(CustomUserMessageAccountStatusException::class);

        $this->checker()
            ->checkPostAuth($account);
    }

    public function testOtherUsersAreAccepted(): void
    {
        $this->assertFalse($this->twoFactorManager()->isEnabledFor($this->getDefaultAccount()));

        foreach ([$this->getDefaultAccount(), new InMemoryUser('other', null)] as $user) {
            $this->checker()
                ->checkPreAuth($user);
            $this->checker()
                ->checkPostAuth($user);
        }
    }

    private function checker(): ApiAccountChecker
    {
        return self::getContainer()->get(ApiAccountChecker::class);
    }
}
