<?php

namespace Runalyze\Service\ElevationCorrection\Strategy;

trait GuessUnknownValuesTrait
{
    protected bool $GuessUnknown = true;

    public function setGuessUnknownFlag(bool $flag = true): void
    {
        $this->GuessUnknown = $flag;
    }

    /**
     * @param array<int, float|int|false|null>|null $altitudes [m]
     * @param int|bool $unknownValue
     */
    public function guessUnknown(?array &$altitudes = null, $unknownValue = -32768): void
    {
        if (! $this->GuessUnknown || $altitudes === null) {
            return;
        }

        $numberOfPoints = count($altitudes);
        $i = 0;

        while ($i < $numberOfPoints && $altitudes[$i] === $unknownValue) {
            $i++;
        }

        $lastKnown = $i < $numberOfPoints ? $altitudes[$i] : null;

        for ($i = 0; $i < $numberOfPoints; $i++) {
            if ($altitudes[$i] === $unknownValue) {
                $altitudes[$i] = $lastKnown;
            } else {
                $lastKnown = $altitudes[$i];
            }
        }
    }
}
