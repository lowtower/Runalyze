<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Controller;

use Runalyze\Bundle\CoreBundle\Component\Account\AccountAccessManager;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\EventListener\SwitchUserListener;
use Runalyze\Bundle\CoreBundle\Repository\AccountAccessEventRepository;
use Runalyze\Bundle\CoreBundle\Repository\AccountRepository;
use Runalyze\Bundle\CoreBundle\Services\SystemHealthProvider;
use Runalyze\Model\Account\UserRole;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin')]
#[IsGranted(new Expression("is_granted('ROLE_ADMIN') and is_granted('IS_AUTHENTICATED_FULLY') and not is_granted('IS_IMPERSONATOR')"))]
final class AdminController extends AbstractController
{
    private const int PAGE_SIZE = 25;

    public function __construct(
        private readonly AccountRepository $accounts,
        private readonly AccountAccessEventRepository $accessEvents,
        private readonly AccountAccessManager $accessManager,
        private readonly SystemHealthProvider $systemHealth,
        private readonly TranslatorInterface $translator,
        #[Autowire(param: 'app.update_disabled')]
        private readonly string $updateDisabled,
        #[Autowire(param: 'app.maintenance')]
        private readonly bool $maintenance,
    ) {}

    #[Route('', name: 'admin_overview', methods: ['GET'])]
    public function overview(): RedirectResponse
    {
        return $this->redirectToRoute('admin_accounts');
    }

    #[Route('/system', name: 'admin_system', methods: ['GET'])]
    public function system(): Response
    {
        return $this->renderPrivate('admin/system.html.twig', [
            'webUpdatesEnabled' => $this->updateDisabled === 'no',
            'health' => $this->systemHealth->getStatus(),
        ]);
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
        $roleId = match ($role) {
            'admin' => UserRole::ROLE_ADMIN,
            'user' => UserRole::ROLE_USER,
            default => null,
        };
        $rows = $this->accounts->findAdministrationRows(
            $q,
            $roleId,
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
        if ($account === null) {
            throw $this->createNotFoundException();
        }

        return $this->renderPrivate('admin/account.html.twig', [
            'account' => $account,
            'accessEvents' => $this->accessEvents->findLatestForAccount($id),
            'suspendForm' => $this->createAccessForm($id, true)->createView(),
            'restoreForm' => $this->createAccessForm($id, false)->createView(),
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

    #[Route('/accounts/{id}/impersonate', name: 'admin_account_impersonate', requirements: [
        'id' => '\\d{1,10}',
    ], methods: ['POST'])]
    public function impersonate(
        int $id,
        Request $request,
        #[Autowire(service: 'security.authentication.switchuser_listener.default')]
        SwitchUserListener $switchUser,
    ): RedirectResponse {
        if (! $this->isCsrfTokenValid('impersonate-account-' . $id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $account = $this->accounts->find($id);
        if (! $account instanceof Account) {
            throw $this->createNotFoundException();
        }
        $administrator = $this->getUser();
        if ($administrator instanceof Account && $administrator->getId() === $id) {
            throw $this->createAccessDeniedException('Cannot switch to the current account.');
        }

        // Support access covers regular accounts; other administrators are managed directly.
        if ($account->getRole() !== UserRole::ROLE_USER) {
            throw $this->createAccessDeniedException('Cannot switch to an administrator account.');
        }

        $switchUser->switchTo($request, $account);

        return $this->redirectToRoute('dashboard', status: Response::HTTP_SEE_OTHER);
    }

    /**
     * @return FormInterface<null>
     */
    private function createAccessForm(int $id, bool $suspend): FormInterface
    {
        $action = $suspend ? 'suspend' : 'restore';

        return $this->createFormBuilder(null, [
            'action' => $this->generateUrl('admin_account_' . $action, [
                'id' => $id,
            ]),
            'csrf_token_id' => $action . '-account-' . $id,
        ])->getForm();
    }

    private function changeAccountAccess(int $id, Request $request, bool $suspend): RedirectResponse
    {
        $form = $this->createAccessForm($id, $suspend);
        $form->handleRequest($request);
        if (! $form->isSubmitted() || ! $form->isValid()) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $target = $this->accounts->find($id);
        if (! $target instanceof Account || $target->getRole() !== UserRole::ROLE_USER || ! $target->isActivated()) {
            throw $this->createNotFoundException();
        }

        $actor = $this->getUser();
        if (! $actor instanceof Account) {
            throw $this->createAccessDeniedException();
        }

        $changed = $suspend
            ? $this->accessManager->suspend($target, $actor)
            : $this->accessManager->restore($target, $actor);
        $message = $changed
            ? ($suspend ? 'Account suspended.' : 'Access restored.')
            : 'The account access state could not be changed.';
        $this->addFlash($changed ? 'success' : 'error', $this->translator->trans($message));

        return $this->redirectToRoute('admin_account', [
            'id' => $id,
        ], Response::HTTP_SEE_OTHER);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function renderPrivate(string $template, array $parameters): Response
    {
        $parameters['dashboardAvailable'] = ! $this->maintenance;
        $response = $this->render($template, $parameters);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
