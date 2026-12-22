<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Security\AdministrationVoter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

#[Group('default')]
final class AdministrationVoterTest extends TestCase
{
    /**
     * @return iterable<string, array{list<string>, int}>
     */
    public static function grantedAttributes(): iterable
    {
        yield 'fully authenticated administrator' => [['ROLE_ADMIN', 'IS_AUTHENTICATED_FULLY'], VoterInterface::ACCESS_GRANTED];
        yield 'remembered administrator' => [['ROLE_ADMIN'], VoterInterface::ACCESS_DENIED];
        yield 'fully authenticated user' => [['IS_AUTHENTICATED_FULLY'], VoterInterface::ACCESS_DENIED];
        yield 'impersonating administrator' => [['ROLE_ADMIN', 'IS_AUTHENTICATED_FULLY', 'IS_IMPERSONATOR'], VoterInterface::ACCESS_DENIED];
    }

    /**
     * @param list<string> $granted
     */
    #[DataProvider('grantedAttributes')]
    public function testAdministrationRequiresFullyAuthenticatedAdministratorWithoutImpersonation(array $granted, int $expected): void
    {
        $decisions = $this->createStub(AccessDecisionManagerInterface::class);
        $decisions->method('decide')->willReturnCallback(
            static fn (TokenInterface $token, array $attributes): bool => in_array($attributes[0], $granted, true)
        );

        $this->assertSame(
            $expected,
            new AdministrationVoter($decisions)->vote($this->createStub(TokenInterface::class), null, [AdministrationVoter::ACCESS])
        );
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
