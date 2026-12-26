<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Controller;

use Runalyze\Bundle\CoreBundle\Component\Account\AccountAccessManager;
use Runalyze\Bundle\CoreBundle\Component\Account\ActivationMailSender;
use Runalyze\Bundle\CoreBundle\Component\Account\UserRole;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Repository\AccountAccessEventRepository;
use Runalyze\Bundle\CoreBundle\Repository\AccountApiTokenRepository;
use Runalyze\Bundle\CoreBundle\Repository\AccountRepository;
use Runalyze\Bundle\CoreBundle\Repository\AccountTwoFactorRepository;
use Runalyze\Bundle\CoreBundle\Security\AdministrationVoter;
use Runalyze\Bundle\CoreBundle\Services\AccountFiles;
use Runalyze\Bundle\CoreBundle\Services\AccountMailer;
use Runalyze\Bundle\CoreBundle\Services\SystemHealthProvider;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Mailer\Exception\ExceptionInterface as MailerException;
use Symfony\Component\Mime\Exception\ExceptionInterface as MimeException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin')]
#[IsGranted(AdministrationVoter::ACCESS)]
final class AdminController extends AbstractAdminController
{
    private const int PAGE_SIZE = 25;

    private const int ACTIVE_DAYS = 30;

    private const int REGISTERED_DAYS = 7;

    public function __construct(
        private readonly AccountRepository $accounts,
        private readonly AccountAccessEventRepository $accessEvents,
        private readonly AccountAccessManager $accessManager,
        private readonly AccountTwoFactorRepository $twoFactors,
        private readonly AccountApiTokenRepository $apiTokens,
        private readonly SystemHealthProvider $systemHealth,
        private readonly TranslatorInterface $translator,
        #[Autowire(param: 'app.update_disabled')]
        private readonly string $updateDisabled,
    ) {}

    #[Route('', name: 'admin_overview', methods: ['GET'])]
    public function overview(ClockInterface $clock): Response
    {
        $now = $clock->now();

        return $this->renderPrivate('admin/overview.html.twig', [
            'accounts' => $this->accounts->countForAdministration(
                $now->modify(sprintf('-%d days', self::ACTIVE_DAYS))->getTimestamp(),
                $now->modify(sprintf('-%d days', self::REGISTERED_DAYS))->getTimestamp()
            ),
            'activeDays' => self::ACTIVE_DAYS,
            'registeredDays' => self::REGISTERED_DAYS,
            'deletions' => $this->accessEvents->findLatestDeletions(),
            'health' => $this->systemHealth->getStatus(),
        ]);
    }

    #[Route('/system', name: 'admin_system', methods: ['GET'])]
    public function system(): Response
    {
        return $this->renderPrivate('admin/system.html.twig', [
            'webUpdatesEnabled' => $this->updateDisabled === 'no',
            'health' => $this->systemHealth->getStatus(),
            'testMailForm' => $this->createTestMailForm()->createView(),
        ]);
    }

    /**
     * An invalid sender address already prevents the mailer from being created, so it is created on demand.
     *
     * @param \Closure(): AccountMailer $mailer
     */
    #[Route('/system/test-mail', name: 'admin_system_test_mail', methods: ['POST'])]
    public function sendTestMail(
        Request $request,
        #[AutowireServiceClosure(AccountMailer::class)]
        \Closure $mailer,
    ): RedirectResponse {
        $this->requireSubmitted($this->createTestMailForm(), $request);
        $account = $this->getUser();
        if (! $account instanceof Account) {
            throw $this->createAccessDeniedException();
        }

        try {
            $mailer()->sendTestMailTo($account);
            $this->addFlash('success', $this->translator->trans('The test mail to %mail% has been sent.', [
                '%mail%' => $account->getMail(),
            ]));
        } catch (MailerException|MimeException $exception) {
            $this->addFlash('error', $this->translator->trans('The test mail could not be sent: %error%', [
                '%error%' => mb_strimwidth($exception->getMessage(), 0, 500, '…'),
            ]));
        }

        return $this->redirectToRoute('admin_system', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/accounts', name: 'admin_accounts', methods: ['GET'])]
    public function accounts(
        #[MapQueryParameter]
        string $q = '',
        #[MapQueryParameter]
        string $role = '',
        #[MapQueryParameter]
        string $status = '',
        #[MapQueryParameter(options: [
            'min_range' => 1,
        ])]
        int $page = 1,
    ): Response {
        $q = trim(mb_substr($q, 0, 100));
        $userRole = match ($role) {
            'admin' => UserRole::Admin,
            'user' => UserRole::User,
            default => null,
        };
        $rows = $this->accounts->findAdministrationRows(
            $q,
            $userRole,
            $status,
            min($page - 1, intdiv(PHP_INT_MAX, self::PAGE_SIZE)) * self::PAGE_SIZE,
            self::PAGE_SIZE + 1
        );

        return $this->renderPrivate('admin/accounts.html.twig', [
            'accounts' => array_slice($rows, 0, self::PAGE_SIZE),
            'filters' => [
                'q' => $q,
                'role' => $role,
                'status' => $status,
            ],
            'page' => $page,
            'hasNextPage' => count($rows) > self::PAGE_SIZE,
        ]);
    }

    #[Route('/accounts/{id}', name: 'admin_account', requirements: [
        'id' => '\\d{1,10}',
    ], methods: ['GET'])]
    public function account(int $id): Response
    {
        $account = $this->accounts->findAdministrationDetails($id);
        $entity = $this->accounts->find($id);
        if ($account === null || ! $entity instanceof Account) {
            throw $this->createNotFoundException();
        }

        $twoFactor = $this->twoFactors->findForAccount($entity);
        $apiTokens = $this->apiTokens->findAllForAccount($entity);
        $revokeTokenForms = [];
        foreach ($apiTokens as $apiToken) {
            $tokenId = (int) $apiToken->getId();
            $revokeTokenForms[$tokenId] = $this->createRevokeApiTokenForm($id, $tokenId)->createView();
        }

        return $this->renderPrivate('admin/account.html.twig', [
            'account' => $account,
            'accessEvents' => $this->accessEvents->findLatestForAccount($id),
            'activationMailForm' => $this->createActivationMailForm($id)->createView(),
            'deleteForm' => $this->createDeletionForm($id)->createView(),
            'suspendForm' => $this->createAccessForm($id, true)->createView(),
            'restoreForm' => $this->createAccessForm($id, false)->createView(),
            'twoFactor' => $twoFactor instanceof \Runalyze\Bundle\CoreBundle\Entity\AccountTwoFactor ? [
                'enabledAt' => $twoFactor->getEnabledAt(),
                'recoveryCodes' => $twoFactor->countRecoveryCodes(),
            ] : null,
            'disableTwoFactorForm' => $this->createDisableTwoFactorForm($id)->createView(),
            'promoteForm' => $this->createRoleForm($id, true)->createView(),
            'demoteForm' => $this->createRoleForm($id, false)->createView(),
            'api_tokens' => $apiTokens,
            'revoke_token_forms' => $revokeTokenForms,
        ]);
    }

    #[Route('/accounts/{id}/suspend', name: 'admin_account_suspend', requirements: [
        'id' => '\\d{1,10}',
    ], methods: ['POST'])]
    public function suspend(int $id, Request $request): RedirectResponse
    {
        return $this->changeAccountAccess($id, $request, true);
    }

    #[Route('/accounts/{id}/restore', name: 'admin_account_restore', requirements: [
        'id' => '\\d{1,10}',
    ], methods: ['POST'])]
    public function restore(int $id, Request $request): RedirectResponse
    {
        return $this->changeAccountAccess($id, $request, false);
    }

    #[Route('/accounts/{id}/promote', name: 'admin_account_promote', requirements: [
        'id' => '\\d{1,10}',
    ], methods: ['POST'])]
    public function promote(int $id, Request $request): RedirectResponse
    {
        return $this->changeRole($id, $request, true);
    }

    #[Route('/accounts/{id}/demote', name: 'admin_account_demote', requirements: [
        'id' => '\\d{1,10}',
    ], methods: ['POST'])]
    public function demote(int $id, Request $request): RedirectResponse
    {
        return $this->changeRole($id, $request, false);
    }

    #[Route('/accounts/{id}/two-factor/disable', name: 'admin_account_two_factor_disable', requirements: [
        'id' => '\\d{1,10}',
    ], methods: ['POST'])]
    public function disableTwoFactor(int $id, Request $request): RedirectResponse
    {
        $this->requireSubmitted($this->createDisableTwoFactorForm($id), $request);
        [$target, $actor] = $this->findTargetAndActor($id);
        $changed = $this->accessManager->disableTwoFactor($target, $actor);

        return $this->redirectWithResult(
            $id,
            $changed,
            'Two-factor authentication has been disabled.',
            'Two-factor authentication could not be disabled.'
        );
    }

    #[Route('/accounts/{id}/api-tokens/{tokenId}/revoke', name: 'admin_account_api_token_revoke', requirements: [
        'id' => '\\d{1,10}',
        'tokenId' => '\\d{1,10}',
    ], methods: ['POST'])]
    public function revokeApiToken(int $id, int $tokenId, Request $request): RedirectResponse
    {
        $this->requireSubmitted($this->createRevokeApiTokenForm($id, $tokenId), $request);
        [$target, $actor] = $this->findTargetAndActor($id);
        $changed = $this->accessManager->revokeApiToken($target, $actor, $tokenId);

        return $this->redirectWithResult(
            $id,
            $changed,
            'The API token has been revoked.',
            'The API token could not be revoked.'
        );
    }

    /**
     * An invalid sender address already prevents the mailer from being created, so the sender is created on demand.
     *
     * @param \Closure(): ActivationMailSender $activationMails
     */
    #[Route('/accounts/{id}/activation-mail', name: 'admin_account_activation_mail', requirements: [
        'id' => '\\d{1,10}',
    ], methods: ['POST'])]
    public function resendActivationMail(
        int $id,
        Request $request,
        #[AutowireServiceClosure(ActivationMailSender::class)]
        \Closure $activationMails,
    ): RedirectResponse {
        $this->requireSubmitted($this->createActivationMailForm($id), $request);
        [$target, $actor] = $this->findTargetAndActor($id, activated: false);

        try {
            $sent = $activationMails()->resend($target, $actor);
        } catch (MailerException|MimeException $exception) {
            $this->addFlash('error', $this->translator->trans('The activation mail could not be sent: %error%', [
                '%error%' => mb_strimwidth($exception->getMessage(), 0, 500, '…'),
            ]));

            return $this->redirectToRoute('admin_account', [
                'id' => $id,
            ], Response::HTTP_SEE_OTHER);
        }

        return $this->redirectWithResult(
            $id,
            $sent,
            'The activation mail has been sent.',
            'The account cannot be activated by mail.'
        );
    }

    #[Route('/accounts/{id}/delete', name: 'admin_account_delete', requirements: [
        'id' => '\\d{1,10}',
    ], methods: ['POST'])]
    public function delete(int $id, Request $request, AccountFiles $files): RedirectResponse
    {
        $form = $this->createDeletionForm($id);
        $this->requireSubmitted($form, $request);
        [$target, $actor] = $this->findTargetAndActor($id, activated: null);
        $username = $target->getUsername();

        if ($form->get('username')->getData() !== trim($username)) {
            return $this->redirectWithResult($id, false, '', 'The username does not match. The account has not been deleted.');
        }

        if (! $this->accessManager->delete($target, $actor)) {
            return $this->redirectWithResult($id, false, '', 'The account could not be deleted.');
        }

        try {
            $files->remove($id);
            $this->addFlash('success', $this->translator->trans('The account %username% has been deleted.', [
                '%username%' => $username,
            ]));
        } catch (IOException) {
            $this->addFlash('warning', $this->translator->trans('The account %username% has been deleted, but not all of its files. Remove the files starting with "%id%-" from the data directory.', [
                '%username%' => $username,
                '%id%' => $id,
            ]));
        }

        return $this->redirectToRoute('admin_accounts', status: Response::HTTP_SEE_OTHER);
    }

    /**
     * @return FormInterface<null>
     */
    private function createDeletionForm(int $id): FormInterface
    {
        return $this->createActionForm('admin_account_delete', [
            'id' => $id,
        ], 'delete-account-' . $id)->add('username', TextType::class, [
            'attr' => [
                'autocomplete' => 'off',
            ],
        ]);
    }

    /**
     * @return FormInterface<null>
     */
    private function createActivationMailForm(int $id): FormInterface
    {
        return $this->createActionForm('admin_account_activation_mail', [
            'id' => $id,
        ], 'send-activation-mail-' . $id);
    }

    /**
     * @return FormInterface<null>
     */
    private function createAccessForm(int $id, bool $suspend): FormInterface
    {
        $action = $suspend ? 'suspend' : 'restore';

        return $this->createActionForm('admin_account_' . $action, [
            'id' => $id,
        ], $action . '-account-' . $id);
    }

    /**
     * @return FormInterface<null>
     */
    private function createTestMailForm(): FormInterface
    {
        return $this->createActionForm('admin_system_test_mail', [], 'send-test-mail');
    }

    /**
     * @return FormInterface<null>
     */
    private function createRoleForm(int $id, bool $promote): FormInterface
    {
        $action = $promote ? 'promote' : 'demote';

        return $this->createActionForm('admin_account_' . $action, [
            'id' => $id,
        ], $action . '-account-' . $id);
    }

    /**
     * @return FormInterface<null>
     */
    private function createDisableTwoFactorForm(int $id): FormInterface
    {
        return $this->createActionForm('admin_account_two_factor_disable', [
            'id' => $id,
        ], 'disable-two-factor-' . $id);
    }

    /**
     * @return FormInterface<null>
     */
    private function createRevokeApiTokenForm(int $id, int $tokenId): FormInterface
    {
        return $this->createActionForm('admin_account_api_token_revoke', [
            'id' => $id,
            'tokenId' => $tokenId,
        ], 'revoke-api-token-' . $id . '-' . $tokenId);
    }

    /**
     * @param bool|null $activated the required state of the target, null for any
     *
     * @return array{Account, Account}
     */
    private function findTargetAndActor(int $id, bool $regularOnly = true, ?bool $activated = true): array
    {
        $target = $this->accounts->find($id);
        if (! $target instanceof Account || ($activated !== null && $target->isActivated() !== $activated)
            || ($regularOnly && $target->getRole() !== UserRole::User)) {
            throw $this->createNotFoundException();
        }

        $actor = $this->getUser();
        if (! $actor instanceof Account) {
            throw $this->createAccessDeniedException();
        }

        return [$target, $actor];
    }

    private function changeAccountAccess(int $id, Request $request, bool $suspend): RedirectResponse
    {
        $this->requireSubmitted($this->createAccessForm($id, $suspend), $request);
        [$target, $actor] = $this->findTargetAndActor($id);
        $changed = $suspend
            ? $this->accessManager->suspend($target, $actor)
            : $this->accessManager->restore($target, $actor);

        return $this->redirectWithResult(
            $id,
            $changed,
            $suspend ? 'Account suspended.' : 'Access restored.',
            'The account access state could not be changed.'
        );
    }

    private function changeRole(int $id, Request $request, bool $promote): RedirectResponse
    {
        $this->requireSubmitted($this->createRoleForm($id, $promote), $request);
        [$target, $actor] = $this->findTargetAndActor($id, false);
        $changed = $promote
            ? $this->accessManager->promote($target, $actor)
            : $this->accessManager->demote($target, $actor);

        return $this->redirectWithResult(
            $id,
            $changed,
            $promote ? 'Administrator rights granted.' : 'Administrator rights revoked.',
            'The role could not be changed.'
        );
    }

    private function redirectWithResult(int $id, bool $changed, string $success, string $failure): RedirectResponse
    {
        $this->addFlash($changed ? 'success' : 'error', $this->translator->trans($changed ? $success : $failure));

        return $this->redirectToRoute('admin_account', [
            'id' => $id,
        ], Response::HTTP_SEE_OTHER);
    }
}
