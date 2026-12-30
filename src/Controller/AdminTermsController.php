<?php

declare(strict_types=1);

namespace App\Controller;

use App\Component\Legal\LegalDocument;
use App\Security\AdministrationVoter;
use App\Services\LegalDocumentStore;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Contracts\Translation\TranslatorInterface;
use UnexpectedValueException;

#[IsGranted(AdministrationVoter::ACCESS)]
final class AdminTermsController extends AbstractAdminController
{
    #[Route('/admin/terms', name: 'admin_terms', defaults: [
        'document' => 'terms',
    ], methods: ['GET', 'POST'])]
    #[Route('/admin/privacy', name: 'admin_privacy', defaults: [
        'document' => 'privacy',
    ], methods: ['GET', 'POST'])]
    public function terms(Request $request, LegalDocumentStore $store, TranslatorInterface $translator, string $document, #[MapQueryParameter] string $language = ''): Response
    {
        $type = LegalDocument::from($document);
        $isTerms = $type === LegalDocument::Terms;
        $route = $isTerms ? 'admin_terms' : 'admin_privacy';
        $languages = $store->languages();
        $language = $language === '' ? $request->getLocale() : $language;
        if (! isset($languages[$language])) {
            throw $this->createNotFoundException();
        }
        $title = $isTerms ? $translator->trans('Terms of use') : $translator->trans('Privacy policy');
        $form = $this->createFormBuilder($store->load($type, $language), [
            'csrf_token_id' => $route . '-' . $language,
            'action' => $this->generateUrl($route, [
                'language' => $language,
            ]),
        ])
            ->add('format', ChoiceType::class, [
                'choices' => [
                    'Plain text' => 'text',
                    'HTML' => 'html',
                ],
                'label' => 'Format',
            ])
            ->add('content', TextareaType::class, [
                'label' => $isTerms ? 'Terms of use' : 'Privacy policy',
                'required' => false,
                'empty_data' => '',
                'attr' => [
                    'rows' => 16,
                    'maxlength' => LegalDocumentStore::MAX_LENGTH,
                ],
                'constraints' => new Length(max: LegalDocumentStore::MAX_LENGTH),
            ])
            ->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{format: string, content: string} $data */
            $data = $form->getData();
            try {
                $store->save($type, $language, $data['format'], $data['content']);
                $this->addFlash('success', $isTerms ? $translator->trans('The terms of use have been saved.') : $translator->trans('The privacy policy has been saved.'));

                return $this->redirectToRoute($route, [
                    'language' => $language,
                ], Response::HTTP_SEE_OTHER);
            } catch (UnexpectedValueException) {
                $form->get('content')->addError(new FormError($translator->trans('The text is too long after HTML sanitization.')));
            }
        }

        $response = $this->renderPrivate('admin/terms.html.twig', [
            'form' => $form->createView(),
            'page_title' => $title,
            'is_terms' => $isTerms,
            'admin_route' => $route,
            'public_route' => $isTerms ? 'terms_of_use' : 'privacy_policy',
            'language' => $language,
            'languages' => $languages,
        ]);

        return $form->isSubmitted() ? $response->setStatusCode(Response::HTTP_UNPROCESSABLE_ENTITY) : $response;
    }
}
