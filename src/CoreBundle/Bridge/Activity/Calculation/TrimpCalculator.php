<?php

namespace Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation;

use Runalyze\Bundle\CoreBundle\Component\Account\Athlete;
use Runalyze\Bundle\CoreBundle\Component\Account\Gender;
use Runalyze\Bundle\CoreBundle\Component\Activity\Tool\TrimpFormula;
use Runalyze\Bundle\CoreBundle\Entity\Training;

class TrimpCalculator
{
    public function __construct(
        protected int $MaximalTrimp = 10000,
        protected int $MaximalTrimpPerHour = 400
    ) {}

    /**
     * @param int $heartRateMaximum [bpm]
     * @param int $heartRateResting [bpm]
     */
    public function calculateFor(Training $activity, Gender $gender, int $heartRateMaximum, int $heartRateResting): void
    {
        $formula = new TrimpFormula(new Athlete($gender, $heartRateMaximum, $heartRateResting));
        $heartRate = $activity->getTrackdata()?->getHeartrate() ?? [];
        $time = $activity->getTrackdata()?->getTime() ?? [];

        $value = (int) ($heartRate !== [] && $time !== []
            ? $formula->valueForTimeSeries($heartRate, $time)
            : $formula->valueFor([
                $activity->getAdapter()
                    ->getAverageHeartRateWithFallbackToTypeOrSport() => $activity->getS() ?? 0.0,
            ]));

        $this->checkIfValueIsOutOfRange($value, $activity);

        $activity->setTrimp($value);
    }

    protected function checkIfValueIsOutOfRange(?int &$value, Training $activity): void
    {
        if ($value !== null) {
            if ($value > $this->MaximalTrimp) {
                $value = null;
            } elseif ($activity->getS() > 0 && $value / ($activity->getS() / 3600) > $this->MaximalTrimpPerHour) {
                $value = null;
            }
        }
    }
}
