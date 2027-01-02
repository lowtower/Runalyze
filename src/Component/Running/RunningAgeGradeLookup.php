<?php

declare(strict_types=1);

namespace App\Component\Running;

use InvalidArgumentException;
use Runalyze\AgeGrade\AgeGrade;
use Runalyze\AgeGrade\Table\LegacyTrackTable;
use Runalyze\AgeGrade\Table\RoadTable;
use Runalyze\AgeGrade\Table\TableInterface;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

#[Exclude]
final readonly class RunningAgeGradeLookup
{
    /**
     * @throws InvalidArgumentException when the age is not positive
     */
    public function __construct(
        private RoadTable $road,
        private LegacyTrackTable $track,
        private int $age
    ) {
        if ($age <= 0) {
            throw new InvalidArgumentException('Age must be positive.');
        }
    }

    public function getAgeGrade(?float $distance, float $seconds, int $yearsAgo = 0, bool $isTrack = false): ?AgeGrade
    {
        if ($distance === null || ! is_finite($seconds) || $seconds <= 0.0) {
            return null;
        }

        $reference = $this->reference($distance, $isTrack);

        return $reference === null ? null : $reference[0]->getAgeGrade($this->age - $yearsAgo, $reference[1], $seconds);
    }

    public function getAgeStandard(float $distance, bool $isTrack = false): ?float
    {
        $reference = $this->reference($distance, $isTrack);

        return $reference === null ? null : $reference[0]->getAgeStandard($this->age, $reference[1]);
    }

    public function getSourceLabel(?float $distance, bool $isTrack = false): ?string
    {
        $reference = $distance === null ? null : $this->reference($distance, $isTrack);

        if ($reference === null) {
            return null;
        }

        return $reference[0] instanceof LegacyTrackTable
            ? 'Runalyze v2.2.0 / WMA'
            : sprintf('Alan Jones / USATF (%d)', $this->road->getEdition());
    }

    /**
     * @return array{TableInterface, float}|null
     */
    private function reference(float $distance, bool $isTrack): ?array
    {
        if (! is_finite($distance)) {
            return null;
        }

        if ($isTrack || $distance < $this->road->getMinimalDistance()) {
            $trackDistance = $this->tableDistance($this->track, $distance);
            if ($trackDistance !== null) {
                return [$this->track, $trackDistance];
            }
        }

        $roadDistance = $this->tableDistance($this->road, $distance);

        return $roadDistance === null ? null : [$this->road, $roadDistance];
    }

    private function tableDistance(TableInterface $table, float $distance): ?float
    {
        $distances = $table->getAvailableDistances();
        // Official race distances are stored to two decimal places in kilometres.
        foreach ($distances as $standardDistance) {
            if ($distance === round($standardDistance, 2)) {
                return $standardDistance;
            }
        }

        return $distance < (array_first($distances) ?? INF) || $distance > (array_last($distances) ?? -INF) ? null : $distance;
    }
}
