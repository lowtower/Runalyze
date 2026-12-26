<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Security;

use Runalyze\Bundle\CoreBundle\Component\Account\UserRole;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecision;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Grants administrators access to active regular accounts whose owner allows support.
 *
 * @extends Voter<string, Account>
 */
final class ImpersonationVoter extends Voter
{
    public const string IMPERSONATE = 'IMPERSONATE';

    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
    ) {}

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::IMPERSONATE && $subject instanceof Account;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        if (! $subject->isEnabled()) {
            $vote?->addReason('The account is not active.');

            return false;
        }

        if ($subject->getRole() !== UserRole::User) {
            $vote?->addReason('Administrators cannot be impersonated.');

            return false;
        }

        if (! $subject->getAllowSupport()) {
            $vote?->addReason('The account does not allow support access.');

            return false;
        }

        $decision = new AccessDecision();

        if ($this->accessDecisionManager->decide($token, [AdministrationVoter::ACCESS], accessDecision: $decision)) {
            return true;
        }

        if (array_any($decision->votes, static fn (Vote $adminVote): bool => $adminVote->reAuthenticationAttribute !== null)) {
            $vote?->requestReAuthentication($attribute);
        }

        return false;
    }
}
