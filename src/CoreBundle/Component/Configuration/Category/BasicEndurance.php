<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Category;

use Runalyze\Bundle\CoreBundle\Component\Configuration\SettingsFieldset;
use Runalyze\Bundle\CoreBundle\Component\Unit\DistanceUnit;

class BasicEndurance extends AbstractFormCategory
{
    /**
     * @var float [ml/kg/min]
     */
    public const float MINIMAL_EFFECTIVE_VO2MAX = 25.0;

    /**
     * @return array<string, string>
     */
    public function getDefaultVariables(): array
    {
        return [
            'BE_MIN_KM_FOR_LONGJOG' => '13',
            'BE_DAYS_FOR_LONGJOGS' => '70',
            'BE_DAYS_FOR_WEEK_KM' => '182',
            'BE_DAYS_FOR_WEEK_KM_MIN' => '70',
            'BE_PERCENTAGE_WEEK_KM' => '0.67',
        ];
    }

    public function getDaysToConsider(): int
    {
        return max($this->getDaysToConsiderForWeeklyMileage(), $this->getDaysToConsiderForLongJogs());
    }

    public function getDaysToConsiderForLongJogs(): int
    {
        return (int) $this->Variables['BE_DAYS_FOR_LONGJOGS'];
    }

    public function getDaysToConsiderForWeeklyMileage(?int $numberOfDaysSinceFirstActivity = null): int
    {
        if ($numberOfDaysSinceFirstActivity !== null) {
            return max(
                min((int) $this->Variables['BE_DAYS_FOR_WEEK_KM'], $numberOfDaysSinceFirstActivity),
                (int) $this->Variables['BE_DAYS_FOR_WEEK_KM_MIN']
            );
        }

        return (int) $this->Variables['BE_DAYS_FOR_WEEK_KM'];
    }

    /**
     * @return int [km]
     */
    public function getMinimalDistanceForLongJog(): int
    {
        return (int) $this->Variables['BE_MIN_KM_FOR_LONGJOG'];
    }

    /**
     * @return float [0.00 .. 1.00]
     */
    public function getPercentageForWeeklyMileage(): float
    {
        return (float) $this->Variables['BE_PERCENTAGE_WEEK_KM'];
    }

    /**
     * @return float [0.00 .. 1.00]
     */
    public function getPercentageForLongJogs(): float
    {
        return 1.0 - $this->getPercentageForWeeklyMileage();
    }

    public function createSettingsFieldset(): SettingsFieldset
    {
        return new SettingsFieldset(
            'basic-endurance',
            $this->translator->trans('Marathon shape'),
            [
                $this->createIntegerField(
                    'BE_MIN_KM_FOR_LONGJOG',
                    $this->translator->trans('Minimal distance for longjogs'),
                    $this->translator->trans('Every run above this distance will be rated.'),
                    unit: DistanceUnit::Kilometer->getAppendix()
                ),
                $this->createIntegerField(
                    'BE_DAYS_FOR_LONGJOGS',
                    $this->translator->trans('Days for longjogs'),
                    $this->translator->trans('Number of days to look at for longjog goal.')
                ),
                $this->createIntegerField(
                    'BE_DAYS_FOR_WEEK_KM',
                    $this->translator->trans('Days for week kilometer'),
                    $this->translator->trans('Number of days to look at for weekly kilometer goal.')
                ),
                $this->createIntegerField(
                    'BE_DAYS_FOR_WEEK_KM_MIN',
                    $this->translator->trans('Days for week kilometer (minimum)'),
                    $this->translator->trans('This value will be used if not enough data is available.')
                ),
                $this->createDecimalField(
                    'BE_PERCENTAGE_WEEK_KM',
                    $this->translator->trans('Factor for week kilometers'),
                    $this->translator->trans('Percentage as value between 0.00 and 1.00.')
                ),
            ]
        );
    }
}
