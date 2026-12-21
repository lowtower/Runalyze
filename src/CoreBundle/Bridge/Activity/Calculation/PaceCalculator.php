<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation;

use Runalyze\Bundle\CoreBundle\Entity\Trackdata;
use Runalyze\Calculation\Activity\PaceSmoother;
use Runalyze\Model\Trackdata\Entity;

class PaceCalculator
{
    public function calculateFor(Trackdata $trackData): void
    {
        $pace = null;

        if ($trackData->hasTime() && $trackData->hasDistance()) {
            $legacyTrackData = new Entity([
                Entity::TIME => $trackData->getTime(),
                Entity::DISTANCE => $trackData->getDistance(),
            ]);

            $pace = self::calculateSeries($legacyTrackData);
        }

        $trackData->setPace($pace);
    }

    /**
     * @return array<int, float|int>
     */
    public static function calculateSeries(Entity $trackData): array
    {
        if (! $trackData->has(Entity::TIME) || ! $trackData->has(Entity::DISTANCE)) {
            return [];
        }

        return new PaceSmoother($trackData, true)->smooth(0.001, PaceSmoother::MODE_DISTANCE);
    }
}
