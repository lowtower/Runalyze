<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Form\Type;

use Runalyze\Activity\LapIntensity;
use Runalyze\Bundle\CoreBundle\Form\AbstractTokenStorageAwareType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * ChoiceType for LapIntensity in the activity forms.
 * @extends AbstractTokenStorageAwareType<LapIntensity|null>
 */
class ActivityLapIntensityChoiceType extends AbstractTokenStorageAwareType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'choices' => LapIntensity::getAll(),
            'choice_label' => fn (LapIntensity $intensity, $key, $index): string => $intensity->getLabel(),
            'choice_value' => fn (?LapIntensity $intensity = null): string => $intensity instanceof LapIntensity ? $intensity->getValue() : '',
        ]);
    }

    public function getParent(): string
    {
        return ChoiceType::class;
    }
}
