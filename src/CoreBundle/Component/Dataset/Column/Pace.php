<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Activity\PaceFormatter;
use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\SummaryMode;
use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;

final class Pace extends AbstractDatasetColumn
{
    // km/h at the ends of the pace bar
    private const array SPEED_RANGES = [
        // pace between 12min/km - 3:20min/km
        InternalSport::Running->value => [
            'min' => 5,
            'max' => 18,
        ],
        // pace between 3min/100m - 1:20min/100
        InternalSport::Swimming->value => [
            'min' => 2,
            'max' => 4.5,
        ],
        InternalSport::Cycling->value => [
            'min' => 10,
            'max' => 32,
        ],
    ];

    public const string DURATION_SUM_WITH_DISTANCE_KEY = 's_sum_with_distance';

    public function label(): string
    {
        return $this->translator->trans('Pace');
    }

    public function stringFor(DatasetContext $context): string
    {
        $pace = $this->secondsPerKilometer($context);
        if ($pace === null) {
            return '';
        }

        $unit = $context->hasSport() ? $context->sport()->getSpeedUnit() : PaceUnit::KilometerPerHour;

        return new PaceFormatter($unit)->format($pace);
    }

    public function summaryMode(): SummaryMode
    {
        return SummaryMode::Average;
    }

    public function cssClass(): string
    {
        return 'small';
    }

    private function secondsPerKilometer(DatasetContext $context): ?int
    {
        $activity = $context->activity();
        $distance = $activity->distance();
        if ($distance === null || $distance <= 0) {
            return null;
        }

        $durationWithDistance = $context->data(self::DURATION_SUM_WITH_DISTANCE_KEY, true);
        if ($durationWithDistance !== null && $durationWithDistance <= 0) {
            return null;
        }

        return PaceFormatter::secondsPerKilometer((float) ($durationWithDistance ?? $activity->duration()), $distance);
    }

    public function valueDependendCssStyle(DatasetContext $context): ?array
    {
        if (! $context->hasSport()) {
            return null;
        }

        $sport = $context->sport();
        $minMax = self::SPEED_RANGES[$sport->getInternalProfileEnum()->value] ?? null;
        $pace = $this->secondsPerKilometer($context);
        if ($minMax === null || $pace === null || $pace <= 0) {
            return null;
        }

        $kmh = PaceUnit::KilometerPerHour->fromBaseUnit($pace);
        $percentage = round(100 * ($kmh - $minMax['min']) / ($minMax['max'] - $minMax['min']));
        $timeFormat = $sport->getSpeedUnit()->isTimeFormat();

        return [
            'class' => $timeFormat ? 'bar gray' : 'bar blue',
            'style' => '--perc: ' . ($timeFormat ? 100 - $percentage : $percentage) . '%;',
        ];
    }
}
