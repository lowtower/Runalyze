<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Security\TwoFactor;

use Runalyze\Bundle\CoreBundle\Services\AjaxLoginResponseFactory;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\TwoFactorFormRendererInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

final readonly class TwoFactorFormRenderer implements TwoFactorFormRendererInterface
{
    public function __construct(
        private Environment $twig,
        private AjaxLoginResponseFactory $ajaxLoginResponseFactory,
    ) {}

    /**
     * @param array<string, mixed> $templateVars
     */
    public function renderForm(Request $request, array $templateVars): Response
    {
        if ($request->isXmlHttpRequest()) {
            return $this->ajaxLoginResponseFactory->create($request);
        }

        return new Response($this->twig->render('login/two_factor.html.twig', $templateVars));
    }
}
