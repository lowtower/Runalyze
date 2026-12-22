<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Security;

use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Grants the administration area to fully authenticated administrators
 * that are not acting on behalf of another account.
 *
 * @extends Voter<string, mixed>
 */
final class AdministrationVoter extends Voter
{
    public const string ACCESS = 'ADMINISTRATION';

    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
    ) {}

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::ACCESS;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return $this->accessDecisionManager->decide($token, ['ROLE_ADMIN'])
            && $this->accessDecisionManager->decide($token, ['IS_AUTHENTICATED_FULLY'])
            && ! $this->accessDecisionManager->decide($token, ['IS_IMPERSONATOR']);
    }
}
