<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

abstract class AbstractAdminController extends AbstractController
{
    /**
     * @param array<string, int|string> $routeParameters
     * @return FormInterface<null>
     */
    protected function createActionForm(string $route, array $routeParameters, string $csrfTokenId): FormInterface
    {
        return $this->createFormBuilder(null, [
            'action' => $this->generateUrl($route, $routeParameters),
            'csrf_token_id' => $csrfTokenId,
        ])->getForm();
    }

    /**
     * @param FormInterface<null> $form
     */
    protected function requireSubmitted(FormInterface $form, Request $request): void
    {
        $form->handleRequest($request);
        if (! $form->isSubmitted() || ! $form->isValid()) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    /**
     * @param array<string, mixed> $parameters
     */
    protected function renderPrivate(string $template, array $parameters): Response
    {
        $parameters['dashboardAvailable'] = $this->getParameter('app.maintenance') !== true;
        $response = $this->render($template, $parameters);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
