<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Category;

use Runalyze\Configuration\Category\BasicEndurance as LegacyBasicEndurance;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @extends AbstractCategory<LegacyBasicEndurance>
 */
class BasicEndurance extends AbstractCategory
{
    /**
     * @param array<string, mixed> $variables
     */
    public function __construct(
        array $variables = [],
        ?TranslatorInterface $translator = null
    ) {
        parent::__construct($variables, $translator);
    }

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

    protected function getLegacyCategoryName(): string
    {
        return LegacyBasicEndurance::class;
    }
}
