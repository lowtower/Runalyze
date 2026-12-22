<?php

namespace Runalyze\Bundle\CoreBundle\EventListener;

use InvalidArgumentException;
use LogicException;
use Psr\Log\LoggerInterface;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Model\Account\UserRole;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationCredentialsNotFoundException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;
use Symfony\Component\Security\Http\Event\SwitchUserEvent;
use Symfony\Component\Security\Http\Firewall\AbstractListener;
use Symfony\Component\Security\Http\Firewall\FirewallListenerInterface;

/**
 * SwitchUserListener allows a user to impersonate another one temporarily
 * (like the Unix su command).
 *
 * @author Fabien Potencier <fabien@symfony.com>
 */
class SwitchUserListener implements FirewallListenerInterface
{
    private readonly string $providerKey;

    /**
     * @param UserProviderInterface<UserInterface> $provider
     * @throws InvalidArgumentException
     */
    public function __construct(
        private readonly TokenStorageInterface $tokenStorage,
        private readonly UserProviderInterface $provider,
        private readonly UserCheckerInterface $userChecker,
        string $providerKey,
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
        private readonly ?LoggerInterface $logger = null,
        private readonly string $usernameParameter = '_switch_user',
        private readonly string $role = 'ROLE_ADMIN',
        private readonly ?EventDispatcherInterface $dispatcher = null
    ) {
        if (empty($providerKey)) {
            throw new InvalidArgumentException('$providerKey must not be empty.');
        }

        $this->providerKey = $providerKey;
    }

    /**
     * Uses the same priority as Symfony's own SwitchUserListener, which inherits it from AbstractListener.
     */
    public static function getPriority(): int
    {
        return AbstractListener::getPriority();
    }

    public function supports(Request $request): ?bool
    {
        return $this->getRequestedUsername($request) !== null;
    }

    /**
     * @throws LogicException if switching to a user failed
     */
    public function authenticate(RequestEvent $event): void
    {
        $this($event);
    }

    /**
     * Handles the switch to another user.
     *
     * @throws LogicException if switching to a user failed
     */
    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();

        $requestedUser = $this->getRequestedUsername($request);

        if ($requestedUser === null) {
            return;
        }

        try {
            if ($requestedUser === '_exit') {
                $this->tokenStorage->setToken($this->attemptExitUser());
            } else {
                $this->switchTo($request, $requestedUser);
            }
        } catch (AuthenticationException $authenticationException) {
            throw new LogicException(sprintf('Switch User failed: "%s"', $authenticationException->getMessage()), $authenticationException->getCode(), $authenticationException);
        }

        $request->query->remove($this->usernameParameter);
        $request->server->set('QUERY_STRING', http_build_query($request->query->all()));

        $response = new RedirectResponse($request->getUri(), Response::HTTP_FOUND);

        $event->setResponse($response);
    }

    public function switchTo(Request $request, Account|string $target): void
    {
        $this->tokenStorage->setToken($this->attemptSwitchUser($request, $target));
    }

    /**
     * Attempts to switch to another user.
     *
     * @throws LogicException if the current user has already been switched
     * @throws AccessDeniedException if nobody is logged in or switching is not allowed
     */
    private function attemptSwitchUser(Request $request, Account|string $target): TokenInterface
    {
        $username = $target instanceof Account ? $target->getUserIdentifier() : $target;
        $token = $this->tokenStorage->getToken();

        if (! $token instanceof TokenInterface) {
            throw new AccessDeniedException('Switching to another user requires a logged in user.');
        }

        $originalToken = $this->getOriginalToken($token);

        if ($originalToken !== false) {
            if ($token->getUserIdentifier() === $username) {
                return $token;
            }

            throw new LogicException(sprintf('You are already switched to "%s" user.', $token->getUserIdentifier()));
        }

        if (! $this->accessDecisionManager->decide($token, [$this->role])
            || ! $this->accessDecisionManager->decide($token, ['IS_AUTHENTICATED_FULLY'])) {
            throw new AccessDeniedException();
        }

        if ($this->logger instanceof LoggerInterface) {
            $this->logger->info('Attempting to switch to user.', [
                'username' => $username,
            ]);
        }

        $user = $target instanceof Account ? $target : $this->provider->loadUserByIdentifier($username);
        if ($user instanceof Account && ! $user->isEnabled()) {
            throw new AccessDeniedException('The target account is not active.');
        }

        // Support access covers regular accounts; administrators are not impersonated.
        if ($user instanceof Account && $user->getRole() !== UserRole::ROLE_USER) {
            throw new AccessDeniedException('Cannot switch to an administrator account.');
        }

        if ($user instanceof Account && $user->getAllowSupport() === false) {
            throw new AccessDeniedException('User does not allow access to his account (allow_support)');
        }

        $this->userChecker->checkPostAuth($user);

        $roles = $user->getRoles();
        $roles[] = 'IS_IMPERSONATOR';

        $newToken = new SwitchUserToken(
            $user,
            $this->providerKey,
            $roles,
            $token
        );

        if ($this->dispatcher instanceof EventDispatcherInterface) {
            $switchEvent = new SwitchUserEvent($request, $user);
            $this->dispatcher->dispatch($switchEvent);
        }

        return $newToken;
    }

    /**
     * Attempts to exit from an already switched user.
     *
     * @throws AuthenticationCredentialsNotFoundException
     */
    private function attemptExitUser(): TokenInterface
    {
        if (false === $original = $this->getOriginalToken($this->tokenStorage->getToken())) {
            throw new AuthenticationCredentialsNotFoundException('Switch User failed: No original token found.');
        }

        if ($this->logger instanceof LoggerInterface) {
            $this->logger->info('Switch user exited for user.', [
                'username' => $original->getUserIdentifier(),
            ]);
        }

        return $original;
    }

    /**
     * Gets the original Token from a switched one.
     *
     * @return TokenInterface|false The original TokenInterface instance, false if the current TokenInterface is not switched
     */
    private function getOriginalToken(?TokenInterface $token): TokenInterface|false
    {
        if (! $token instanceof SwitchUserToken) {
            return false;
        }

        return $token->getOriginalToken();
    }

    private function getRequestedUsername(Request $request): ?string
    {
        $value = $request->query->get($this->usernameParameter)
            ?? $request->request->get($this->usernameParameter);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
