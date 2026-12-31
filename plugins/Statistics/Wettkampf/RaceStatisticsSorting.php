<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\Wettkampf;

use App\Component\Unit\PaceUnit;
use App\Repository\RaceresultRepository;

/**
 * @phpstan-import-type RaceStatisticsRow from RaceresultRepository
 */
enum RaceStatisticsSorting: string
{
    case DefaultOrder = 'default';
    case Date = 'date';
    case Name = 'name';
    case Distance = 'distance';
    case Time = 'time';
    case Grade = 'grade';
    case Pace = 'pace';
    case HeartRate = 'heartRate';
    case Weather = 'weather';
    case Overall = 'overall';
    case AgeGroup = 'ageGroup';
    case Gender = 'gender';

    /**
     * @param RaceStatisticsRow $race
     */
    public function valueOf(array $race, ?float $grade, int $pace, PaceUnit $paceUnit): int|float|string|null
    {
        return match ($this) {
            self::DefaultOrder => null,
            self::Date => $race['time'],
            self::Name => $race['name'],
            self::Distance => $race['officialDistance'] > 0 ? $race['officialDistance'] : null,
            self::Time => $race['officialTime'] > 0 ? $race['officialTime'] : null,
            self::Grade => $grade,
            self::Pace => $pace > 0 ? $paceUnit->fromBaseUnit($pace) : null,
            self::HeartRate => $race['pulseAvg'] > 0 ? $race['pulseAvg'] : null,
            self::Weather => $race['temperature'],
            self::Overall => $race['placeTotal'],
            self::AgeGroup => $race['placeAgeclass'],
            self::Gender => $race['placeGender'],
        };
    }

    /**
     * @template T of array{comparisonValue: int|float|string|null, ...}
     * @param array<int, T> $rows
     * @return array<int, T>
     */
    public function sort(array $rows, bool $ascending): array
    {
        if ($this === self::DefaultOrder) {
            return $rows;
        }

        uasort($rows, static function (array $a, array $b) use ($ascending): int {
            $left = $a['comparisonValue'];
            $right = $b['comparisonValue'];
            if ($left === null || $right === null) {
                return ($left === null) <=> ($right === null);
            }

            $comparison = is_string($left) && is_string($right)
                ? strnatcasecmp($left, $right)
                : $left <=> $right;

            return $ascending ? $comparison : -$comparison;
        });

        return $rows;
    }
}
