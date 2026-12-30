<?php

declare(strict_types=1);

namespace App\Controller;

use App\Component\Legal\LegalDocument;
use App\Services\LegalDocumentStore;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

final class TermsController extends AbstractController
{
    #[Route('/{_locale}/terms', name: 'terms_of_use', defaults: [
        'document' => 'terms',
    ], methods: ['GET'])]
    #[Route('/{_locale}/privacy', name: 'privacy_policy', defaults: [
        'document' => 'privacy',
    ], methods: ['GET'])]
    public function terms(Request $request, LegalDocumentStore $store, TranslatorInterface $translator, string $document): Response
    {
        $type = LegalDocument::from($document);
        $isTerms = $type === LegalDocument::Terms;
        $entry = $store->resolve($type, $request->getLocale());
        $response = $this->render('register/terms.html.twig', [
            ...$entry,
            'page_title' => $isTerms ? $translator->trans('Terms of use') : $translator->trans('Privacy policy'),
            'is_terms' => $isTerms,
            'content_language_name' => $store->languages()[$entry['language']] ?? $entry['language'],
        ]);
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
