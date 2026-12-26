<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Account\UserRole;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Security\AdministrationVoter;
use Runalyze\Bundle\CoreBundle\Security\ImpersonationVoter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecision;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

#[Group('default')]
final class ImpersonationVoterTest extends TestCase
{
    private function createVoter(bool $administrator): ImpersonationVoter
    {
        $decisions = $this->createStub(AccessDecisionManagerInterface::class);
        $decisions->method('decide')->willReturnCallback(
            static fn (TokenInterface $token, array $attributes): bool => $administrator && $attributes === [AdministrationVoter::ACCESS]
        );

        return new ImpersonationVoter($decisions);
    }

    private static function createSupportedAccount(): Account
    {
        return new Account(1_700_000_000)
            ->setActivationHash(null)
            ->setAllowSupport(true);
    }

    public function testAdministratorMaySwitchToActiveAccountAllowingSupport(): void
    {
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->createVoter(true)->vote(
            $this->createStub(TokenInterface::class),
            self::createSupportedAccount(),
            [ImpersonationVoter::IMPERSONATE]
        ));
    }

    public function testOtherUsersMayNotSwitch(): void
    {
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->createVoter(false)->vote(
            $this->createStub(TokenInterface::class),
            self::createSupportedAccount(),
            [ImpersonationVoter::IMPERSONATE]
        ));
    }

    public function testAdministratorWithOlderLoginIsAskedForThePassword(): void
    {
        $decisions = $this->createStub(AccessDecisionManagerInterface::class);
        $decisions->method('decide')->willReturnCallback(
            static function (TokenInterface $token, array $attributes, mixed $object, AccessDecision $decision): bool {
                $adminVote = new Vote();
                $adminVote->requestReAuthentication(AdministrationVoter::ACCESS);
                $decision->votes[] = $adminVote;

                return false;
            }
        );
        $vote = new Vote();

        $this->assertSame(VoterInterface::ACCESS_DENIED, new ImpersonationVoter($decisions)->vote(
            $this->createStub(TokenInterface::class),
            self::createSupportedAccount(),
            [ImpersonationVoter::IMPERSONATE],
            $vote
        ));
        $this->assertSame(ImpersonationVoter::IMPERSONATE, $vote->reAuthenticationAttribute);
    }

    /**
     * @return iterable<string, array{Account, string}>
     */
    public static function provideProtectedAccounts(): iterable
    {
        yield 'suspended' => [self::createSupportedAccount()->setSuspended(true), 'The account is not active.'];
        yield 'not activated' => [self::createSupportedAccount()->setActivationHash('hash'), 'The account is not active.'];
        yield 'administrator' => [self::createSupportedAccount()->setRole(UserRole::Admin), 'Administrators cannot be impersonated.'];
        yield 'without consent' => [self::createSupportedAccount()->setAllowSupport(false), 'The account does not allow support access.'];
    }

    #[DataProvider('provideProtectedAccounts')]
    public function testProtectedAccountsAreDeniedWithReason(Account $account, string $reason): void
    {
        $vote = new Vote();

        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->createVoter(true)->vote(
            $this->createStub(TokenInterface::class),
            $account,
            [ImpersonationVoter::IMPERSONATE],
            $vote
        ));
        $this->assertSame([$reason], $vote->reasons);
    }

    public function testOtherAttributesAndSubjectsAreAbstained(): void
    {
        $voter = $this->createVoter(true);
        $token = $this->createStub(TokenInterface::class);

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, self::createSupportedAccount(), ['ROLE_ADMIN']));
        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, null, [ImpersonationVoter::IMPERSONATE]));
    }
}
