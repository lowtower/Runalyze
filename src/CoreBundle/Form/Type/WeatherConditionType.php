<?php

namespace Runalyze\Bundle\CoreBundle\Form\Type;

use Runalyze\Data\Weather\Condition;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @extends AbstractType<int|null>
 */
class WeatherConditionType extends AbstractType
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'choices' => Condition::completeList(),
            'choice_label' => fn ($value, $key, $index): string => new Condition($value, $this->translator)->string(),
            'choice_translation_domain' => false,
        ]);
    }

    public function getParent(): string
    {
        return ChoiceType::class;
    }
}
