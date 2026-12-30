<?php

declare(strict_types=1);

namespace App\Controller;

use App\Security\AdministrationVoter;
use App\Services\TermsOfUseStore;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Contracts\Translation\TranslatorInterface;
use UnexpectedValueException;

#[IsGranted(AdministrationVoter::ACCESS)]
final class AdminTermsController extends AbstractAdminController
{
    #[Route('/admin/terms', name: 'admin_terms', methods: ['GET', 'POST'])]
    public function terms(Request $request, TermsOfUseStore $store, TranslatorInterface $translator): Response
    {
        $form = $this->createFormBuilder($store->load(), [
            'csrf_token_id' => 'admin_terms',
        ])
            ->add('format', ChoiceType::class, [
                'choices' => [
                    'Plain text' => 'text',
                    'HTML' => 'html',
                ],
                'label' => 'Format',
            ])
            ->add('content', TextareaType::class, [
                'label' => 'Terms of use',
                'required' => false,
                'empty_data' => '',
                'attr' => [
                    'rows' => 16,
                    'maxlength' => TermsOfUseStore::MAX_LENGTH,
                ],
                'constraints' => new Length(max: TermsOfUseStore::MAX_LENGTH),
            ])
            ->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{format: string, content: string} $data */
            $data = $form->getData();
            try {
                $store->save($data['format'], $data['content']);
                $this->addFlash('success', $translator->trans('The terms of use have been saved.'));

                return $this->redirectToRoute('admin_terms', status: Response::HTTP_SEE_OTHER);
            } catch (UnexpectedValueException) {
                $form->get('content')->addError(new FormError($translator->trans('The terms of use are too long after HTML sanitization.')));
            }
        }

        $response = $this->renderPrivate('admin/terms.html.twig', [
            'form' => $form->createView(),
            'page_title' => $translator->trans('Terms of use'),
        ]);

        return $form->isSubmitted() ? $response->setStatusCode(Response::HTTP_UNPROCESSABLE_ENTITY) : $response;
    }
}
