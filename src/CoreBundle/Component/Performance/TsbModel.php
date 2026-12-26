<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Performance;

/**
 * Training stress balance (TSB) as difference between chronic (CTL) and acute training load (ATL)
 *
 * @see http://fellrnr.com/wiki/Modeling_Human_Performance#The_TSB_Model
 */
final readonly class TsbModel extends AbstractPerformanceModel
{
    private float $ctlGain;

    private float $atlGain;

    /**
     * @param array<int, float|int> $trimp TRIMP by day, 0 for today
     */
    public function __construct(array $trimp, int $ctlDays = 42, int $atlDays = 7)
    {
        $this->ctlGain = 2 / ($ctlDays + 1);
        $this->atlGain = 2 / ($atlDays + 1);

        parent::__construct($trimp, $this->ctlGain, 1 - $this->ctlGain, $this->atlGain, 1 - $this->atlGain, 1);
    }

    /**
     * @return float number of days required to reach TSB[n+x] <= 0
     */
    public function restDays(float $ctl, float $atl): float
    {
        if ($atl <= 0.0 || $this->atlGain === $this->ctlGain || $this->ctlGain >= 1.0 || $this->atlGain >= 1.0) {
            return 0.0;
        }

        return max(0.0, log(max(1.0, $ctl) / $atl) / log((1 - $this->atlGain) / (1 - $this->ctlGain)));
    }

    /**
     * @return float maximal trimp value to keep TSB[n+1] >= 0
     */
    public function maxTrimpToBalanced(float $ctl, float $atl): float
    {
        return $this->ctlGain === $this->atlGain ? 0.0 : ($atl - $ctl) / ($this->ctlGain - $this->atlGain);
    }
}
