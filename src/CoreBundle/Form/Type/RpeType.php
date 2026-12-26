<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Rate of perceived exertion on the CR10 scale of Borg
 *
 * @extends AbstractType<int|null>
 */
class RpeType extends AbstractType
{
    public function __construct(
        private readonly TranslatorInterface $translator
    ) {}

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'choices' => [
                '1 - ' . $this->translator->trans('Very light') => 1,
                '2 - ' . $this->translator->trans('Light') => 2,
                '3 - ' . $this->translator->trans('Moderate') => 3,
                '4 - ' . $this->translator->trans('Somewhat hard') => 4,
                '5 - ' . $this->translator->trans('Hard') => 5,
                '6 - ' . $this->translator->trans('Hard') => 6,
                '7 - ' . $this->translator->trans('Very Hard') => 7,
                '8 - ' . $this->translator->trans('Very Hard') => 8,
                '9 - ' . $this->translator->trans('Extremely hard') => 9,
                '10 - ' . $this->translator->trans('Maximal exertion') => 10,
            ],
            'choice_translation_domain' => false,
            'placeholder' => '-',
        ]);
    }

    public function getParent(): string
    {
        return ChoiceType::class;
    }
}
