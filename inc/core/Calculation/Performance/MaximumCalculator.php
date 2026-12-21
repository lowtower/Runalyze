<?php

namespace Runalyze\Calculation\Performance;

use Runalyze\Sports\Performance\Model\AbstractModel;

class MaximumCalculator
{
    protected int $MaxFitness = 0;

    protected int $MaxFatigue = 0;

    protected int $MaxTrimp = 0;

    /**
     * @param \Closure $modelCreator Closure that takes an trimp array as argument and creates a performance model.
     * @param array<int, float|int> $data
     * @throws \InvalidArgumentException
     */
    public function __construct(\Closure $modelCreator, array $data)
    {
        $model = $modelCreator($data);

        if ($model instanceof AbstractModel) {
            $model->calculate();
            $this->MaxFitness = $model->maxFitness();
            $this->MaxFatigue = $model->maxFatigue();

            if ($data !== []) {
                $this->MaxTrimp = (int) round(max($data));
            }
        } else {
            throw new \InvalidArgumentException('Closure has to create an instance of Model.');
        }
    }

    public function maxFitness(): int
    {
        return $this->MaxFitness;
    }

    public function maxFatigue(): int
    {
        return $this->MaxFatigue;
    }

    public function maxTrimp(): int
    {
        return $this->MaxTrimp;
    }
}
