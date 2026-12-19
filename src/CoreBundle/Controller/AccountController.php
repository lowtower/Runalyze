<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Controller;

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Form\RecoverPasswordType;
use Runalyze\Bundle\CoreBundle\Repository\AccountRepository;
use Runalyze\Bundle\CoreBundle\Services\AccountMailer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Validator\Constraints\NotBlank;

#[Route(path: '/{_locale}/account')]
class AccountController extends AbstractController
{
    public function __construct(
        private readonly AccountRepository $accountRepository,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly AccountMailer $accountMailer,
        private readonly ClockInterface $clock
    ) {}

    #[Route(path: '/delete/{hash}/confirmed', name: 'account_delete_confirmed', requirements: [
        'hash' => '[[:xdigit:]]{32}',
    ], methods: ['GET'])]
    public function deleteAccountConfirmedAction(string $hash, Request $request): Response
    {
        $accountToDelete = $this->accountRepository
            ->findOneBy([
                'deletionHash' => $hash,
            ]);

        if (! $accountToDelete instanceof Account) {
            return $this->render('account/delete/problem.html.twig');
        }

        $currentUser = $this->getUser();
        $isCurrentUser = $currentUser instanceof Account && $currentUser->getId() === $accountToDelete->getId();

        $this->accountRepository
            ->deleteByHash($hash);

        if ($isCurrentUser) {
            $this->tokenStorage->setToken(null);
            $request->getSession()
                ->invalidate();
        }

        return $this->render('account/delete/success.html.twig');
    }

    #[Route(path: '/delete/{hash}', name: 'account_delete', requirements: [
        'hash' => '[[:xdigit:]]{32}',
    ], methods: ['GET'])]
    public function deleteAccountAction(string $hash): Response
    {
        $account = $this->accountRepository
            ->findOneBy([
                'deletionHash' => $hash,
            ]);

        if (! $account instanceof Account) {
            return $this->render('account/delete/problem.html.twig');
        }

        return $this->render('account/delete/please_confirm.html.twig', [
            'deletionHash' => $hash,
            'username' => $account->getUsername(),
        ]);
    }

    #[Route(path: '/recover/{hash}', name: 'account_recover_hash', requirements: [
        'hash' => '[[:xdigit:]]{32}',
    ], methods: ['GET', 'POST'])]
    public function recoverForHashAction(string $hash, Request $request, UserPasswordHasherInterface $passwordHasher): Response
    {
        $account = $this->accountRepository
            ->findOneBy([
                'changepwHash' => $hash,
            ]);

        if (! $account instanceof Account || ! $account->hasValidChangePasswordHashAt($this->clock->now()->getTimestamp())) {
            return $this->render('account/recover/hash_invalid.html.twig', [
                'recoverHash' => $hash,
            ]);
        }

        $form = $this->createForm(RecoverPasswordType::class, $account);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $account->setNewSalt();
            $account->setPassword($passwordHasher->hashPassword($account, $account->getPlainPassword()));
            $account->removeChangePasswordHash();

            $this->accountRepository
                ->save($account);

            return $this->render('account/recover/success.html.twig');
        }

        return $this->render('account/recover/form_new_password.html.twig', [
            'recoverHash' => $hash,
            'form' => $form->createView(),
            'username' => $account->getUsername(),
        ]);
    }

    #[Route(
        path: '/recover',
        name: 'account_recover',
        methods: ['GET', 'POST']
    )]
    #[RateLimit(
        'password_recovery_ip',
        key: new Expression('request.getClientIp() ?? "unknown"'),
        methods: ['POST']
    )]
    public function recoverAction(
        Request $request,
        #[Target('password_recovery_account')]
        RateLimiterFactoryInterface $accountLimiter
    ): Response {
        $form = $this->createFormBuilder(null, [
            'csrf_token_id' => 'password_recovery',
        ])
            ->add('username', TextType::class, [
                'constraints' => [new NotBlank()],
                'attr' => [
                    'autofocus' => true,
                ],
            ])->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $identifier = $form->get('username')->getData();
            $account = is_string($identifier) ? $this->accountRepository->loadUserByIdentifier($identifier) : null;

            if ($account instanceof Account && $accountLimiter->create((string) $account->getId())->consume()->isAccepted()) {
                $account->setNewChangePasswordHash($this->clock->now()->getTimestamp());
                $this->accountRepository->save($account);
                $this->accountMailer->sendRecoverPasswordLinkTo($account);
            }

            return $this->render('account/recover/mail_delivered.html.twig');
        }

        return $this->render('account/recover/form_send_mail.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/activate/{hash}', name: 'account_activate', requirements: [
        'hash' => '[[:xdigit:]]{32}',
    ], methods: ['GET'])]
    #[Route(path: '/activate/{hash}/{username}', name: 'account_activate_with_username', requirements: [
        'hash' => '[[:xdigit:]]{32}',
    ], methods: ['GET'])]
    public function activateAccountAction(string $hash, ?string $username = null): Response
    {
        if ($this->accountRepository->activateByHash($hash)) {
            return $this->render('account/activate/success.html.twig');
        }

        if ($username !== null && $this->accountRepository->loadUserByIdentifier($username) instanceof Account) {
            return $this->render('account/activate/success.html.twig', [
                'username' => $username,
                'alreadyActivated' => true,
            ]);
        }

        return $this->render('account/activate/problem.html.twig');
    }
}
