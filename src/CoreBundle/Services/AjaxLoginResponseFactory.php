<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

final readonly class AjaxLoginResponseFactory
{
    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
        private Environment $twig
    ) {}

    public function create(Request $request): Response
    {
        $loginUrl = $this->urlGenerator->generate('login', [
            '_locale' => $request->getLocale(),
        ]);
        $response = new Response($this->twig->render('login/ajax_not_logged_in.html.twig', [
            'login_url' => $loginUrl,
        ]));
        $response->headers->set('X-Runalyze-Login-Url', $loginUrl);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
