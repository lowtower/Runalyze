<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Security\Api;

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Security\TwoFactor\TwoFactorManager;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\HttpBasicAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\CustomCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * HTTP Basic authentication that accepts an API token in place of the password.
 *
 * The password itself is not sufficient for accounts with two-factor authentication.
 */
final readonly class ApiAuthenticator implements AuthenticatorInterface, AuthenticationEntryPointInterface
{
    /**
     * @param UserProviderInterface<Account> $userProvider
     */
    public function __construct(
        private HttpBasicAuthenticator $httpBasicAuthenticator,
        private UserProviderInterface $userProvider,
        private ApiTokenManager $apiTokenManager,
        private TwoFactorManager $twoFactorManager,
    ) {}

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return $this->httpBasicAuthenticator->start($request, $authException);
    }

    public function supports(Request $request): ?bool
    {
        return $this->httpBasicAuthenticator->supports($request);
    }

    public function authenticate(Request $request): Passport
    {
        $credentials = (string) $request->headers->get('PHP_AUTH_PW');
        if (! $this->apiTokenManager->isToken($credentials)) {
            return $this->httpBasicAuthenticator->authenticate($request);
        }

        return new Passport(
            new UserBadge((string) $request->headers->get('PHP_AUTH_USER'), $this->userProvider->loadUserByIdentifier(...)),
            new CustomCredentials(
                fn (string $token, UserInterface $user): bool => $user instanceof Account && $this->apiTokenManager->use($user, $token),
                $credentials
            )
        );
    }

    /**
     * @throws CustomUserMessageAccountStatusException
     */
    public function createToken(Passport $passport, string $firewallName): TokenInterface
    {
        $user = $passport->getUser();
        if ($passport->hasBadge(PasswordCredentials::class) && $user instanceof Account && $this->twoFactorManager->isEnabledFor($user)) {
            throw new CustomUserMessageAccountStatusException('Accounts with two-factor authentication need an API token.');
        }

        return $this->httpBasicAuthenticator->createToken($passport, $firewallName);
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return $this->httpBasicAuthenticator->onAuthenticationSuccess($request, $token, $firewallName);
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return $this->httpBasicAuthenticator->onAuthenticationFailure($request, $exception);
    }
}
