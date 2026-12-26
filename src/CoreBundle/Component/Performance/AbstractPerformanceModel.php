<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Performance;

/**
 * Fitness and fatigue decrease every day and increase with every activity.
 *
 * @see http://fellrnr.com/wiki/Modeling_Human_Performance
 */
abstract readonly class AbstractPerformanceModel
{
    /**
     * @var non-empty-array<int, float>
     */
    private array $fitness;

    /**
     * @var non-empty-array<int, float>
     */
    private array $fatigue;

    /**
     * @param array<int, float|int> $trimp TRIMP by day, 0 for today, the model ends today or at the last given day
     * @param float $fitnessGain proportion of the TRIMP that is added to the fitness
     * @param float $fitnessDecay proportion of the fitness that remains after one day
     * @param float $fatigueGain proportion of the TRIMP that is added to the fatigue
     * @param float $fatigueDecay proportion of the fatigue that remains after one day
     */
    protected function __construct(
        array $trimp,
        float $fitnessGain,
        float $fitnessDecay,
        float $fatigueGain,
        float $fatigueDecay,
        private int $fatigueWeight
    ) {
        $firstDay = $trimp === [] ? 0 : min(array_keys($trimp));
        $lastDay = max([0, ...array_keys($trimp)]);
        $fitness = [];
        $fatigue = [];
        $currentFitness = 0.0;
        $currentFatigue = 0.0;

        foreach (range($firstDay, $lastDay) as $day) {
            $currentFitness = $fitnessGain * ($trimp[$day] ?? 0) + $fitnessDecay * $currentFitness;
            $currentFatigue = $fatigueGain * ($trimp[$day] ?? 0) + $fatigueDecay * $currentFatigue;
            $fitness[$day] = $currentFitness;
            $fatigue[$day] = $currentFatigue;
        }

        $this->fitness = $fitness;
        $this->fatigue = $fatigue;
    }

    final public function maxFitness(): int
    {
        return (int) round(max($this->fitness));
    }

    final public function maxFatigue(): int
    {
        return (int) round(max($this->fatigue));
    }

    /**
     * @param int $day 0 for today, -1 for yesterday
     */
    final public function fitnessAt(int $day): int
    {
        return (int) round($this->fitness[$day] ?? 0.0);
    }

    /**
     * @param int $day 0 for today, -1 for yesterday
     */
    final public function fatigueAt(int $day): int
    {
        return (int) round($this->fatigue[$day] ?? 0.0);
    }

    /**
     * @param int $day 0 for today, -1 for yesterday
     */
    final public function performanceAt(int $day): int
    {
        return (int) round(($this->fitness[$day] ?? 0.0) - $this->fatigueWeight * ($this->fatigue[$day] ?? 0.0));
    }
}
