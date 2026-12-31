<?php

declare(strict_types=1);

namespace App\Controller;

use App\Form\Type\EnergyKcalType;
use App\Form\Type\HeartRateType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Sample page of the components in templates/components, for developers only.
 */
final class UiController extends AbstractController
{
    #[Route(path: '/_ui', name: 'ui_components', methods: ['GET', 'POST'], env: ['dev', 'test'])]
    public function componentsAction(Request $request): Response
    {
        $form = $this->createSampleForm()->handleRequest($request);

        return $this->render('ui/components.html.twig', [
            'theme' => $request->query->get('theme') === 'dark' ? 'runalyze-dark' : 'runalyze',
            'form' => $form,
        ]);
    }

    /**
     * @return FormInterface<mixed>
     */
    private function createSampleForm(): FormInterface
    {
        return $this->createFormBuilder(null, [
            'translation_domain' => false,
            'csrf_protection' => false,
        ])
            ->add('title', TextType::class, [
                'help' => 'Shown in the calendar.',
                'constraints' => [new NotBlank()],
            ])
            ->add('date', DateType::class, [
                'required' => false,
            ])
            ->add('sport', ChoiceType::class, [
                'choices' => [
                    'Running' => 'running',
                    'Cycling' => 'cycling',
                    'Swimming' => 'swimming',
                ],
                'choice_translation_domain' => false,
            ])
            ->add('energy', EnergyKcalType::class, [
                'required' => false,
            ])
            ->add('heartRate', HeartRateType::class, [
                'required' => false,
            ])
            ->add('file', FileType::class, [
                'required' => false,
            ])
            ->add('surface', ChoiceType::class, [
                'choices' => [
                    'Road' => 'road',
                    'Trail' => 'trail',
                    'Track' => 'track',
                ],
                'choice_translation_domain' => false,
                'expanded' => true,
                'data' => 'road',
            ])
            ->add('notes', TextareaType::class, [
                'required' => false,
            ])
            ->add('public', CheckboxType::class, [
                'required' => false,
                'help' => 'Everyone with the link can see the activity.',
            ])
            ->add('save', SubmitType::class)
            ->getForm();
    }
}
