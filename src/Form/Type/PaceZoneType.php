<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Component\Activity\Tool\PaceZones;
use App\Component\Unit\PaceUnit;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @phpstan-import-type PaceZone from PaceZones
 *
 * @extends AbstractType<PaceZone>
 */
class PaceZoneType extends AbstractType
{
    public function __construct(
        private readonly TranslatorInterface $translator
    ) {}

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'required' => false,
                'constraints' => [new Length(max: 25)],
                'attr' => [
                    'maxlength' => 25,
                ],
            ])
            ->add('pace', PaceType::class, [
                'unit' => $options['unit'],
                'invalid_message' => $options['unit']->isTimeFormat()
                    ? $this->translator->trans('Please enter a pace such as 4:30.')
                    : $this->translator->trans('Please enter a speed such as 12.5.'),
                'constraints' => [new NotBlank()],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('unit')
            ->setAllowedTypes('unit', PaceUnit::class);
    }
}
