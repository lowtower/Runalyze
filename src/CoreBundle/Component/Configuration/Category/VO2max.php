<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Category;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\Parameter;
use Runalyze\Bundle\CoreBundle\Component\Configuration\SettingsField;
use Runalyze\Bundle\CoreBundle\Component\Configuration\SettingsFieldset;
use Runalyze\Bundle\CoreBundle\Component\Unit\DistanceUnit;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Twig\Markup;

class VO2max extends AbstractFormCategory
{
    /**
     * @return array<string, string>
     */
    public function getDefaultVariables(): array
    {
        return [
            'VO2MAX_DAYS' => '30',
            'VO2MAX_MANUAL_CORRECTOR' => '',
            'VO2MAX_MANUAL_VALUE' => '',
            'VO2MAX_USE_CORRECTION_FOR_ELEVATION' => 'false',
            'VO2MAX_CORRECTION_POSITIVE_ELEVATION' => '2',
            'VO2MAX_CORRECTION_NEGATIVE_ELEVATION' => '-1',
        ];
    }

    public function useManualValue(): bool
    {
        return $this->getManualValue() > 0.0;
    }

    public function getManualValue(): float
    {
        return (float) str_replace(',', '.', (string) ($this->Variables['VO2MAX_MANUAL_VALUE'] ?? ''));
    }

    public function useManualFactor(): bool
    {
        $factor = $this->Variables['VO2MAX_MANUAL_CORRECTOR'];

        return $factor !== null && $factor !== '';
    }

    public function getManualFactor(): float
    {
        return (float) $this->Variables['VO2MAX_MANUAL_CORRECTOR'];
    }

    public function getNumberOfDaysToConsider(): int
    {
        return (int) $this->Variables['VO2MAX_DAYS'];
    }

    public function useCorrectionForElevation(): bool
    {
        return $this->Variables['VO2MAX_USE_CORRECTION_FOR_ELEVATION'] == 'true';
    }

    /**
     * @return int [m]
     */
    public function getAdditionalDistancePerPositiveElevation(): int
    {
        return (int) $this->Variables['VO2MAX_CORRECTION_POSITIVE_ELEVATION'];
    }

    /**
     * @return int [m]
     */
    public function getAdditionalDistancePerNegativeElevation(): int
    {
        return (int) $this->Variables['VO2MAX_CORRECTION_NEGATIVE_ELEVATION'];
    }

    public function createSettingsFieldset(): SettingsFieldset
    {
        return new SettingsFieldset(
            'vo2max',
            new Markup($this->translator->trans('VO<sub>2</sub>max estimation'), 'UTF-8'),
            [
                $this->createIntegerField(
                    'VO2MAX_DAYS',
                    new Markup($this->translator->trans('Time constant length for VO<sub>2</sub>max'), 'UTF-8'),
                    $this->translator->trans('Time constant length for VO<sub>2</sub>max rolling average'),
                    ReloadFlag::ALL
                ),
                $this->createDecimalField(
                    'VO2MAX_MANUAL_CORRECTOR',
                    $this->translator->trans('Manual correction factor'),
                    $this->translator->trans('Manual correction factor (e.g. 0.9), if the automatic factor does not fit. Can be left empty.')
                        . '<br>' . sprintf($this->translator->trans('Value must be between %s and %s.'), '0.50', '2.00'),
                    ReloadFlag::ALL,
                    min: 0.50,
                    max: 2.00,
                    nullable: true
                ),
                new SettingsField(
                    'VO2MAX_MANUAL_VALUE',
                    new Parameter((string) $this->Variables['VO2MAX_MANUAL_VALUE']),
                    new Markup($this->translator->trans('Use fixed VO<sub>2</sub>max value'), 'UTF-8'),
                    $this->translator->trans('Fixed VO<sub>2</sub>max value (e.g. 55), if the estimation does not fit. Can be left empty.'),
                    ReloadFlag::PLUGINS
                ),
                $this->createCheckbox(
                    'VO2MAX_USE_CORRECTION_FOR_ELEVATION',
                    $this->translator->trans('Adapt for elevation'),
                    $this->translator->trans('The distance can be corrected by a formula from Peter Greif to adapt for elevation.')
                ),
                $this->createIntegerField(
                    'VO2MAX_CORRECTION_POSITIVE_ELEVATION',
                    $this->translator->trans('Correction per positive elevation'),
                    $this->translator->trans('Add for each meter upwards X meter to the distance.') . ' (' . $this->translator->trans('Only for VO2max estimation') . ')',
                    unit: DistanceUnit::Meter->getAppendix()
                ),
                $this->createIntegerField(
                    'VO2MAX_CORRECTION_NEGATIVE_ELEVATION',
                    $this->translator->trans('Correction per negative elevation'),
                    $this->translator->trans('Add for each meter downwards X meter to the distance.') . ' (' . $this->translator->trans('Only for VO2max estimation') . ')',
                    unit: DistanceUnit::Meter->getAppendix()
                ),
            ]
        );
    }
}
