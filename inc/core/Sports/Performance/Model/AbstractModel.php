<?php

namespace Runalyze\Sports\Performance\Model;

/**
 * Model for human performance
 *
 * @see http://fellrnr.com/wiki/Modeling_Human_Performance
 */
abstract class AbstractModel
{
    /**
     * @var int
     */
    public const FITNESS = 0;

    /**
     * @var int
     */
    public const FATIGUE = 1;

    /**
     * @var int
     */
    public const PERFORMANCE = 2;

    /**
     * @var array<int, float|int>
     */
    protected array $Trimp = [];

    /**
     * @var array<int, float|int>
     */
    protected array $Fitness = [];

    /**
     * @var array<int, float|int>
     */
    protected array $Fatigue = [];

    /**
     * @var array<int, float|int>
     */
    protected array $Performance = [];

    protected int $RangeStart = 0;

    protected int $RangeEnd = 0;

    private bool $hasRange = false;

    /**
     * @param array<int, float|int> $trimpData array('days back' => 'trimp value')
     */
    public function __construct(array $trimpData)
    {
        ksort($trimpData);

        $this->Trimp = $trimpData;
    }

    final public function setRange(int $from, int $to): void
    {
        $this->RangeStart = $from;
        $this->RangeEnd = $to;
        $this->hasRange = true;
    }

    final public function calculate(): void
    {
        if (! $this->hasRange) {
            if ($this->Trimp === []) {
                $this->setRange(0, 0);
            } else {
                $Keys = array_keys($this->Trimp);
                $this->setRange($Keys[0], max(0, end($Keys)));
            }
        }

        $this->prepareArrays();
        $this->calculateArrays();
        $this->finishArrays();
    }

    protected function prepareArrays(): void
    {
        $this->Fitness[$this->RangeStart - 1] = 0;
        $this->Fatigue[$this->RangeStart - 1] = 0;
        $this->Performance[$this->RangeStart - 1] = 0;
    }

    protected function finishArrays(): void
    {
        unset($this->Fitness[$this->RangeStart - 1]);
        unset($this->Fatigue[$this->RangeStart - 1]);
        unset($this->Performance[$this->RangeStart - 1]);
    }

    abstract protected function calculateArrays(): void;

    /**
     * @return array<int, mixed[]> array(enum => data)
     */
    final public function getArrays(): array
    {
        return [
            self::FITNESS => $this->Fitness,
            self::FATIGUE => $this->Fatigue,
            self::PERFORMANCE => $this->Performance,
        ];
    }

    final public function maxFitness(): int
    {
        return $this->Fitness === [] ? 0 : (int) round(max($this->Fitness));
    }

    final public function maxFatigue(): int
    {
        return $this->Fatigue === [] ? 0 : (int) round(max($this->Fatigue));
    }

    final public function maxPerformance(): int
    {
        return $this->Performance === [] ? 0 : (int) round(max($this->Performance));
    }

    final public function minPerformance(): int
    {
        return $this->Performance === [] ? 0 : (int) round(min($this->Performance));
    }

    /**
     * @param int $index 0 for today
     */
    final public function fitnessAt(int $index): int
    {
        return $this->at($index, self::FITNESS);
    }

    /**
     * @param int $index 0 for today
     */
    final public function fatigueAt(int $index): int
    {
        return $this->at($index, self::FATIGUE);
    }

    /**
     * @param int $index 0 for today
     */
    final public function performanceAt(int $index): int
    {
        return $this->at($index, self::PERFORMANCE);
    }

    /**
     * @param int $index e.g. -1 for yesterday
     * @param int $enum enum for value
     */
    private function at(int $index, int $enum): int
    {
        $Array = $this->arrayFor($enum);

        if (isset($Array[$index])) {
            return (int) round($Array[$index]);
        }

        return 0;
    }

    /**
     * @return array<int, float|int>
     */
    private function arrayFor(int $enum): array
    {
        return match ($enum) {
            self::FITNESS => $this->Fitness,
            self::FATIGUE => $this->Fatigue,
            self::PERFORMANCE => $this->Performance,
            default => [],
        };
    }
}
