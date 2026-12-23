<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Controller\Settings;

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Form\Settings\EnableTwoFactorType;
use Runalyze\Bundle\CoreBundle\Security\TwoFactor\TwoFactorEnrolment;
use Runalyze\Bundle\CoreBundle\Security\TwoFactor\TwoFactorManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted('ROLE_USER')]
#[IsGranted(new Expression("not is_granted('IS_IMPERSONATOR')"))]
#[IsGranted('IS_AUTHENTICATED_RECENTLY')]
final class TwoFactorController extends AbstractController
{
    public function __construct(
        private readonly TwoFactorManager $twoFactorManager,
        private readonly TwoFactorEnrolment $enrolment,
        private readonly TranslatorInterface $translator,
    ) {}

    #[Route(path: '/settings/two-factor', name: 'settings-two-factor', methods: ['GET', 'POST'])]
    public function overviewAction(Request $request, #[CurrentUser] Account $account): Response
    {
        if ($this->twoFactorManager->isEnabledFor($account)) {
            return $this->renderPrivately('settings/two-factor/enabled.html.twig', [
                'remaining_recovery_codes' => $this->twoFactorManager->countRecoveryCodes($account),
            ]);
        }

        $secret = $this->enrolment->getSecret($request->getSession(), $account);
        $form = $this->createForm(EnableTwoFactorType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $recoveryCodes = $this->twoFactorManager->enable($account, $secret, (string) $form->get('code')->getData());
            if ($recoveryCodes !== null) {
                $this->enrolment->clear($request->getSession());

                return $this->renderRecoveryCodes($recoveryCodes);
            }

            $form->get('code')->addError(new FormError($this->translator->trans('This code is not valid. Please try the current one.')));
        }

        return $this->renderPrivately('settings/two-factor/enable.html.twig', [
            'form' => $form,
            'qr_code' => $this->enrolment->createQrCode($secret, $account),
            'secret' => $secret,
        ]);
    }

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '/settings/two-factor/recovery-codes', name: 'settings-two-factor-recovery-codes', methods: ['POST'])]
    public function regenerateRecoveryCodesAction(Request $request, #[CurrentUser] Account $account): Response
    {
        $this->denyInvalidCsrfToken('two-factor-recovery-codes', $request);
        $recoveryCodes = $this->twoFactorManager->regenerateRecoveryCodes($account);

        return $recoveryCodes === null ? $this->redirectToRoute('settings-two-factor') : $this->renderRecoveryCodes($recoveryCodes);
    }

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '/settings/two-factor/disable', name: 'settings-two-factor-disable', methods: ['POST'])]
    public function disableAction(Request $request, #[CurrentUser] Account $account): RedirectResponse
    {
        $this->denyInvalidCsrfToken('two-factor-disable', $request);

        if ($this->twoFactorManager->disable($account)) {
            $this->addFlash('success', $this->translator->trans('Two-factor authentication has been disabled.'));
        }

        return $this->redirectToRoute('settings-two-factor');
    }

    /**
     * @throws AccessDeniedException
     */
    private function denyInvalidCsrfToken(string $id, Request $request): void
    {
        if (! $this->isCsrfTokenValid($id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    /**
     * @param list<string> $recoveryCodes
     */
    private function renderRecoveryCodes(array $recoveryCodes): Response
    {
        return $this->renderPrivately('settings/two-factor/recovery-codes.html.twig', [
            'recovery_codes' => $recoveryCodes,
        ]);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function renderPrivately(string $template, array $parameters): Response
    {
        $response = $this->render($template, $parameters);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
