<?php

declare(strict_types=1);

namespace Runalyze\Sports\ClimbQuantification;

interface AdditiveClimbQuantificationInterface extends ClimbQuantificationInterface
{
    /**
     * @param array<int, array{float|int, float|int}> $distancesAndGradients [[km, gradient in 0.00 .. 1.00], ...]
     * @param int $altitudeAtTop [m]
     */
    public function getScoreForProfile(array $distancesAndGradients, int $altitudeAtTop = 0): float;
}
