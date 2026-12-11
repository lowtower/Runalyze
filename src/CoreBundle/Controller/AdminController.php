<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Controller;

use Runalyze\Bundle\CoreBundle\Repository\AccountRepository;
use Runalyze\Model\Account\UserRole;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin', defaults: [
    '_runalyze_profile' => false,
])]
#[IsGranted(new Expression("is_granted('ROLE_ADMIN') and is_granted('IS_AUTHENTICATED_FULLY') and not is_granted('IS_IMPERSONATOR')"))]
final class AdminController extends AbstractController
{
    private const int PAGE_SIZE = 25;

    public function __construct(
        private readonly AccountRepository $accounts
    ) {}

    #[Route('', name: 'admin_overview', methods: ['GET'])]
    public function overview(): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        return $this->redirectToRoute('admin_accounts');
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
        ]);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function renderPrivate(string $template, array $parameters): Response
    {
        $response = $this->render($template, $parameters);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
