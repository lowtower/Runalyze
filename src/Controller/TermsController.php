<?php

declare(strict_types=1);

namespace App\Controller;

use App\Services\TermsOfUseStore;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

final class TermsController extends AbstractController
{
    #[Route('/{_locale}/terms', name: 'terms_of_use', methods: ['GET'])]
    public function terms(TermsOfUseStore $store, TranslatorInterface $translator): Response
    {
        $response = $this->render('register/terms.html.twig', [
            ...$store->load(),
            'page_title' => $translator->trans('Terms of use'),
        ]);
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
