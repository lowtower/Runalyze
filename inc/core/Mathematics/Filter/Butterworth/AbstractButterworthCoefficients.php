<?php

namespace Runalyze\Mathematics\Filter\Butterworth;

abstract class AbstractButterworthCoefficients
{
    /**
     * @var array<int, float>
     */
    protected $InputCoefficients = [];

    /**
     * @var array<int, float>
     */
    protected $OutputCoefficients = [];

    /**
     * @param float $normalizedFrequency
     */
    public function __construct($normalizedFrequency)
    {
        $this->OutputCoefficients[0] = 1.0;

        $this->calculateCoefficients($normalizedFrequency);
    }

    /**
     * @param float $frequencyRatio
     */
    abstract protected function calculateCoefficients($frequencyRatio): void;

    /**
     * @return array<int, float>
     */
    public function getInputCoefficients()
    {
        return $this->InputCoefficients;
    }

    /**
     * @return array<int, float>
     */
    public function getOutputCoefficients()
    {
        return $this->OutputCoefficients;
    }
}
