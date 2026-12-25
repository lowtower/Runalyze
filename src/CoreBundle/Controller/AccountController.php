<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Controller;

use Psr\Log\LoggerInterface;
use Runalyze\Bundle\CoreBundle\Component\Account\ClientIpRateLimitKey;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Form\RecoverPasswordType;
use Runalyze\Bundle\CoreBundle\Repository\AccountRepository;
use Runalyze\Bundle\CoreBundle\Services\AccountFiles;
use Runalyze\Bundle\CoreBundle\Services\AccountMailer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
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
    ], methods: ['POST'])]
    public function deleteAccountConfirmedAction(string $hash, Request $request, AccountFiles $files, LoggerInterface $logger): Response
    {
        $accountToDelete = $this->accountRepository
            ->findOneBy([
                'deletionHash' => $hash,
            ]);

        if (! $accountToDelete instanceof Account || ! $accountToDelete->hasValidDeletionHashAt($this->clock->now()->getTimestamp())) {
            return $this->render('account/delete/problem.html.twig');
        }

        $form = $this->createDeletionForm($hash);
        $form->handleRequest($request);

        if (! $form->isSubmitted() || ! $form->isValid()) {
            return $this->renderDeletionConfirmation($accountToDelete, $form);
        }

        // The entity loses its id when it is removed.
        $accountId = (int) $accountToDelete->getId();
        $currentUser = $this->getUser();
        $isCurrentUser = $currentUser instanceof Account && $currentUser->getId() === $accountId;

        $this->accountRepository
            ->deleteByHash($hash);

        if ($isCurrentUser) {
            $this->tokenStorage->setToken(null);
            $request->getSession()
                ->invalidate();
        }

        $filesRemoved = true;
        try {
            $files->remove($accountId);
        } catch (IOException $exception) {
            $filesRemoved = false;
            $logger->error('Not all files of the deleted account {account} could be removed.', [
                'account' => $accountId,
                'exception' => $exception,
            ]);
        }

        return $this->render('account/delete/success.html.twig', [
            'files_removed' => $filesRemoved,
        ]);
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

        if (! $account instanceof Account || ! $account->hasValidDeletionHashAt($this->clock->now()->getTimestamp())) {
            return $this->render('account/delete/problem.html.twig');
        }

        return $this->renderDeletionConfirmation($account, $this->createDeletionForm($hash));
    }

    /**
     * @return FormInterface<null>
     */
    private function createDeletionForm(string $hash): FormInterface
    {
        return $this->createFormBuilder(null, [
            'action' => $this->generateUrl('account_delete_confirmed', [
                'hash' => $hash,
            ]),
        ])->getForm();
    }

    /**
     * @param FormInterface<null> $form
     */
    private function renderDeletionConfirmation(Account $account, FormInterface $form): Response
    {
        return $this->render('account/delete/please_confirm.html.twig', [
            'form' => $form,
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
            return $this->render('account/recover/hash_invalid.html.twig');
        }

        $form = $this->createForm(RecoverPasswordType::class, $account, [
            'csrf_token_id' => 'password_recovery_change_' . hash('sha256', $hash),
        ]);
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
        ]);
    }

    #[Route(
        path: '/recover',
        name: 'account_recover',
        methods: ['GET', 'POST']
    )]
    #[RateLimit(
        'password_recovery_ip',
        key: ClientIpRateLimitKey::resolve(...),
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
