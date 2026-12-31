<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\MonthlyStats;

use App\Entity\Account;
use App\Repository\TrainingRepository;
use App\Services\Selection\Selection;
use App\Services\Selection\SportSelectionFactory;
use App\Twig\DisplayableTime;
use App\Twig\DisplayableValue;
use App\Twig\ValueExtension;
use RuntimeException;

final class MonthlyStatisticsData
{
    private const int LEVELS = 5;

    private float $maximum = 1.0;

    /**
     * @var array<int, array<int, float>>
     */
    private array $data = [];

    private ?ValueExtension $valueExtension = null;

    public function __construct(
        private readonly Selection $sportSelection,
        private readonly MonthlyStatisticsMetricSelection $metricSelection,
        TrainingRepository $trainingRepository,
        Account $account
    ) {
        $this->fetchDataFrom($trainingRepository, $account);
    }

    private function fetchDataFrom(TrainingRepository $trainingRepository, Account $account): void
    {
        $stats = $trainingRepository->getMonthlyStatsFor($account, $this->getColumn(), $this->getSportId());

        foreach ($stats as $result) {
            $year = (int) $result['year'];
            $month = (int) $result['month'];
            $value = (float) $result['value'];

            $this->data[$year] ??= array_fill(1, 12, 0.0);

            $this->data[$year][$month] = $value;

            if ($value > $this->maximum) {
                $this->maximum = $value;
            }
        }
    }

    private function getColumn(): ?string
    {
        return match ($this->metricSelection->getCurrentKey()) {
            MonthlyStatisticsMetricSelection::DISTANCE => 'distance',
            MonthlyStatisticsMetricSelection::TIME => 's',
            MonthlyStatisticsMetricSelection::ENERGY => 'kcal',
            MonthlyStatisticsMetricSelection::ELEVATION => 'elevation',
            MonthlyStatisticsMetricSelection::TRIMP => 'trimp',
            default => null,
        };
    }

    private function getSportId(): ?int
    {
        if (! $this->sportSelection->hasCurrentKey() || $this->sportSelection->getCurrentKey() == SportSelectionFactory::ALL) {
            return null;
        }

        return (int) $this->sportSelection->getCurrentKey();
    }

    public function setValueExtension(ValueExtension $valueExtension): void
    {
        $this->valueExtension = $valueExtension;
    }

    public function getSportSelection(): Selection
    {
        return $this->sportSelection;
    }

    public function getMetricSelection(): MonthlyStatisticsMetricSelection
    {
        return $this->metricSelection;
    }

    public function isEmpty(): bool
    {
        return $this->data === [];
    }

    /**
     * @return list<int> years with activities, the latest one first
     * @throws RuntimeException
     */
    public function getYears(): array
    {
        if ($this->data === []) {
            throw new RuntimeException('MonthlyStatisticsData::getYears() called with no data available; check isEmpty() first.');
        }

        $years = array_keys($this->data);
        rsort($years);

        return $years;
    }

    /**
     * @throws RuntimeException if setValueExtension() has not been called yet
     */
    public function getValue(int $year, int $month): DisplayableValue|DisplayableTime
    {
        if (! $this->valueExtension instanceof ValueExtension) {
            throw new RuntimeException('Value extension must be set');
        }

        $rawValue = $this->getRawValue($year, $month);

        return match ($this->metricSelection->getCurrentKey()) {
            MonthlyStatisticsMetricSelection::DISTANCE => $this->valueExtension->distance($rawValue),
            MonthlyStatisticsMetricSelection::TIME => new DisplayableTime($rawValue),
            MonthlyStatisticsMetricSelection::ENERGY => $this->valueExtension->energy($rawValue),
            MonthlyStatisticsMetricSelection::ELEVATION => $this->valueExtension->elevation($rawValue),
            default => new DisplayableValue($rawValue, ''),
        };
    }

    public function getRawValue(int $year, int $month): float
    {
        if (isset($this->data[$year]) && isset($this->data[$year][$month])) {
            return $this->data[$year][$month];
        }

        return 0.0;
    }

    /**
     * @return int from 0 for a month without a value to LEVELS for the highest value
     */
    public function getLevel(int $year, int $month): int
    {
        return (int) ceil(self::LEVELS * max(0.0, $this->getRawValue($year, $month)) / $this->maximum);
    }

    public function getMaximum(): float
    {
        return $this->maximum;
    }
}
