<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import\Data;

use Runalyze\Bundle\CoreBundle\Component\Activity\Round\RoundCollection;

final readonly class RoundCollectionFiller
{
    public function __construct(
        private RoundCollection $Rounds
    ) {}

    /**
     * @param array<int, float|int|numeric-string|null> $time
     * @param array<int, float|int|numeric-string|null> $distance
     */
    public function fillTimesFromArray(array $time, array $distance): void
    {
        $this->fillFromArray($time, $distance, false);
    }

    /**
     * @param array<int, float|int|numeric-string|null> $time
     * @param array<int, float|int|numeric-string|null> $distance
     */
    public function fillDistancesFromArray(array $time, array $distance): void
    {
        $this->fillFromArray($time, $distance, true);
    }

    /**
     * @param array<int, float|int|numeric-string|null> $time
     * @param array<int, float|int|numeric-string|null> $distance
     */
    private function fillFromArray(array $time, array $distance, bool $fillByDistance): void
    {
        $totalDistance = 0;
        $totalTime = 0;
        $size = min(count($time), count($distance));
        $i = 0;

        foreach ($this->Rounds->getElements() as $round) {
            if ($fillByDistance) {
                $timeToMoveTo = $round->getDuration();

                while ($i < $size - 1 && $timeToMoveTo > $time[$i] - $totalTime) {
                    $i++;
                }

                $round->setDistance($distance[$i] - $totalDistance);
            } else {
                $distanceToMoveTo = $round->getDistance();

                while ($i < $size - 1 && $distanceToMoveTo > $distance[$i] - $totalDistance) {
                    $i++;
                }

                $round->setDuration($time[$i] - $totalTime);
            }

            $totalTime = $time[$i];
            $totalDistance = $distance[$i];
        }
    }
}
