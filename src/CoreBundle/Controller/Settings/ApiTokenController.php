<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Controller\Settings;

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Form\Settings\CreateApiTokenType;
use Runalyze\Bundle\CoreBundle\Repository\AccountApiTokenRepository;
use Runalyze\Bundle\CoreBundle\Security\Api\ApiTokenManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted('ROLE_USER')]
#[IsGranted(new Expression("not is_granted('IS_IMPERSONATOR')"))]
#[IsGranted('IS_AUTHENTICATED_RECENTLY')]
final class ApiTokenController extends AbstractController
{
    public function __construct(
        private readonly ApiTokenManager $apiTokenManager,
        private readonly AccountApiTokenRepository $apiTokenRepository,
        private readonly TranslatorInterface $translator,
    ) {}

    #[Route(path: '/settings/api-tokens', name: 'settings-api-tokens', methods: ['GET', 'POST'])]
    public function overviewAction(Request $request, #[CurrentUser] Account $account): Response
    {
        $newToken = null;
        $form = $this->createForm(CreateApiTokenType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $newToken = $this->apiTokenManager->create($account, (string) $form->get('name')->getData());
            $form = $this->createForm(CreateApiTokenType::class);
        }

        $response = $this->render('settings/api-tokens.html.twig', [
            'form' => $form,
            'new_token' => $newToken,
            'tokens' => $this->apiTokenRepository->findAllForAccount($account),
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    /**
     * @throws AccessDeniedException
     * @throws NotFoundHttpException
     */
    #[Route(path: '/settings/api-tokens/{id}/revoke', name: 'settings-api-tokens-revoke', requirements: [
        'id' => '\d+',
    ], methods: ['POST'])]
    public function revokeAction(int $id, Request $request, #[CurrentUser] Account $account): RedirectResponse
    {
        if (! $this->isCsrfTokenValid('revoke-api-token', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        if (! $this->apiTokenManager->revoke($account, $id)) {
            throw $this->createNotFoundException();
        }

        $this->addFlash('success', $this->translator->trans('The API token has been revoked.'));

        return $this->redirectToRoute('settings-api-tokens');
    }
}
