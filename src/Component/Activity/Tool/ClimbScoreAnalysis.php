<?php

declare(strict_types=1);

namespace App\Component\Activity\Tool;

use App\Bridge\Activity\Calculation\ClimbFinder;
use App\Bridge\Activity\Calculation\ClimbScore;
use App\Bridge\Activity\Calculation\ClimbScoreCalculator;
use App\Bridge\Activity\Calculation\FietsIndex;
use App\Bridge\Activity\Calculation\FlatOrHillyAnalyzer;
use App\Bridge\Activity\Calculation\RamerDouglasPeucker;
use App\Model\Trackdata\Climb\ClimbProfile;

final readonly class ClimbScoreAnalysis
{
    public function __construct(
        private RamerDouglasPeucker $reducer,
        private FietsIndex $fietsIndex,
        private ClimbScore $score
    ) {}

    /**
     * @param array<int, int|float|null>|null $distances Kilometres
     * @param array<int, int|float|null>|null $elevations Metres
     * @return array{score: float, percentageFlat: float, percentageHilly: float, climbs: list<array{indexStart: int, indexEnd: int, distanceStart: float, distance: float, elevation: float, gradient: float, category: string, scoreFietsSum: float}>}|null
     */
    public function analyze(?array $distances, ?array $elevations): ?array
    {
        if ($distances === null || $elevations === null || count($distances) < 4 || count($distances) !== count($elevations)) {
            return null;
        }

        // The detail plot omits both boundary samples. All indices refer to that trimmed profile.
        $x = [];
        $y = [];
        $last = count($distances) - 1;
        for ($i = 1; $i < $last; ++$i) {
            $distance = $distances[$i] ?? null;
            $elevation = $elevations[$i] ?? null;
            if ($distance === null || $elevation === null || ! is_finite($distance) || ! is_finite($elevation)) {
                return null;
            }
            if ($distance < ($x[$i - 2] ?? 0.0)) {
                return null;
            }
            $x[] = (float) $distance;
            $y[] = (float) $elevation;
        }

        $length = $x[count($x) - 1] - $x[0];
        if ($length <= 0.0) {
            return null;
        }

        $indices = $this->reducer->reduce($x, $y, ClimbFinder::EPSILON_DEFAULT);
        $scores = [];
        $climbs = [];
        $count = count($indices);
        for ($i = 1; $i < $count; ++$i) {
            $start = $indices[$i - 1];
            $end = $indices[$i];
            $distance = $x[$end] - $x[$start];
            $gain = $y[$end] - $y[$start];
            if ($distance <= ClimbScoreCalculator::CLIMB_DISTANCE_THRESHOLD || $gain <= 0.0) {
                continue;
            }

            // At a pause the chart uses the last timestamp at the same distance.
            $from = self::lastSample($x, $start);
            $to = self::lastSample($x, $end);
            $profile = ClimbProfile::getClimbProfileFor(
                array_slice($x, $from, $to - $from + 1),
                array_slice($y, $from, $to - $from + 1),
                ClimbFinder::EPSILON_FOR_CLIMB_PROFILE
            );
            $fiets = $this->fietsIndex->getScoreForProfile($profile->getDistancesWithGradients(), $y[$end]);
            $gradient = 100 * ($gain / 1000) / $distance;
            if ($gradient >= 100 * ClimbScoreCalculator::CLIMB_GRADIENT_THRESHOLD) {
                $scores[] = $fiets;
            }

            $category = match (true) {
                $fiets >= 6.5 => 'hc',
                $fiets >= 5.0 => '1',
                $fiets >= 3.5 => '2',
                $fiets >= 2.0 => '3',
                $fiets >= 0.5 => '4',
                $fiets >= 0.25 => '5',
                default => null,
            };
            if ($category !== null) {
                $climbs[] = [
                    'indexStart' => $from,
                    'indexEnd' => $to,
                    'distanceStart' => $x[$start],
                    'distance' => $distance,
                    'elevation' => $gain,
                    'gradient' => $gradient,
                    'category' => $category,
                    'scoreFietsSum' => $fiets,
                ];
            }
        }

        $flat = self::flatFraction($x, $y);

        return [
            'score' => $this->score->calculate($scores, $length, $flat),
            'percentageFlat' => 100 * $flat,
            'percentageHilly' => 100 * (1 - $flat),
            'climbs' => $climbs,
        ];
    }

    /**
     * @param list<float> $distances
     */
    private static function lastSample(array $distances, int $index): int
    {
        while (($distances[$index + 1] ?? null) === $distances[$index]) {
            ++$index;
        }

        return $index;
    }

    /**
     * @param list<float> $distances
     * @param list<float> $elevations
     */
    private static function flatFraction(array $distances, array $elevations): float
    {
        $profile = ClimbProfile::getClimbProfileFor($distances, $elevations);
        $flat = 0.0;
        $threshold = FlatOrHillyAnalyzer::DEFAULT_GRADIENT_THRESHOLD;
        foreach ($profile->getDistancesWithGradients() as $index => [$distance, $gradient]) {
            if ($gradient >= -$threshold && $gradient < $threshold) {
                // In the detail view the first measured slope also covers the distance from zero.
                $flat += $distance + ($index === 0 ? $distances[0] : 0.0);
            }
        }

        return min(1.0, $flat / $distances[count($distances) - 1]);
    }
}
