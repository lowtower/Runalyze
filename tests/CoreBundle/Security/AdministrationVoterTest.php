<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Security\AdministrationVoter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

#[Group('default')]
final class AdministrationVoterTest extends TestCase
{
    /**
     * @return iterable<string, array{list<string>, int, bool}>
     */
    public static function grantedAttributes(): iterable
    {
        yield 'recently authenticated administrator' => [['ROLE_ADMIN', 'IS_AUTHENTICATED_RECENTLY'], VoterInterface::ACCESS_GRANTED, false];
        yield 'administrator with older login' => [['ROLE_ADMIN', 'IS_AUTHENTICATED_FULLY'], VoterInterface::ACCESS_DENIED, true];
        yield 'remembered administrator' => [['ROLE_ADMIN'], VoterInterface::ACCESS_DENIED, true];
        yield 'recently authenticated user' => [['IS_AUTHENTICATED_RECENTLY'], VoterInterface::ACCESS_DENIED, false];
        yield 'impersonating administrator' => [['ROLE_ADMIN', 'IS_AUTHENTICATED_RECENTLY', 'IS_IMPERSONATOR'], VoterInterface::ACCESS_DENIED, false];
    }

    /**
     * @param list<string> $granted
     */
    #[DataProvider('grantedAttributes')]
    public function testAdministrationRequiresRecentlyAuthenticatedAdministratorWithoutImpersonation(array $granted, int $expected, bool $asksForPassword): void
    {
        $decisions = $this->createStub(AccessDecisionManagerInterface::class);
        $decisions->method('decide')->willReturnCallback(
            static fn (TokenInterface $token, array $attributes): bool => in_array($attributes[0], $granted, true)
        );

        $vote = new Vote();

        $this->assertSame(
            $expected,
            new AdministrationVoter($decisions)->vote($this->createStub(TokenInterface::class), null, [AdministrationVoter::ACCESS], $vote)
        );
        $this->assertSame($asksForPassword ? AdministrationVoter::ACCESS : null, $vote->reAuthenticationAttribute);
    }

    public function testOtherAttributesAreAbstained(): void
    {
        $decisions = $this->createMock(AccessDecisionManagerInterface::class);
        $decisions->expects($this->never())->method('decide');

        $this->assertSame(
            VoterInterface::ACCESS_ABSTAIN,
            new AdministrationVoter($decisions)->vote($this->createStub(TokenInterface::class), null, ['ROLE_ADMIN'])
        );
    }
}
