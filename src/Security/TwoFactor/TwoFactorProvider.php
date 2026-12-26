<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

use App\Entity\Account;
use Scheb\TwoFactorBundle\Security\TwoFactor\AuthenticationContextInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\AuthenticationMethodProviderInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\TwoFactorFormRendererInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\TwoFactorProviderInterface;
use SensitiveParameter;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('scheb_two_factor.provider', [
    'alias' => self::NAME,
])]
final readonly class TwoFactorProvider implements TwoFactorProviderInterface, AuthenticationMethodProviderInterface
{
    public const string NAME = 'authenticator';

    /**
     * One-time password in the terms of RFC 8176.
     */
    private const string AUTHENTICATION_METHOD = 'otp';

    public function __construct(
        private TwoFactorManager $twoFactorManager,
        private TwoFactorFormRenderer $formRenderer,
    ) {}

    public function beginAuthentication(AuthenticationContextInterface $context): bool
    {
        $user = $context->getUser();

        return $user instanceof Account && $this->twoFactorManager->isEnabledFor($user);
    }

    public function needsPreparation(): bool
    {
        return false;
    }

    public function prepareAuthentication(object $user): void {}

    public function validateAuthenticationCode(object $user, #[SensitiveParameter] string $authenticationCode): bool
    {
        return $user instanceof Account && $this->twoFactorManager->verify($user, $authenticationCode);
    }

    public function getFormRenderer(): TwoFactorFormRendererInterface
    {
        return $this->formRenderer;
    }

    public function getAuthenticationMethod(): string
    {
        return self::AUTHENTICATION_METHOD;
    }
}
