<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Tool;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Math\SubSegmentMaximization;

class BestSubSegmentsStatistics
{
    protected TrackSeries $Trackdata;

    protected ?SubSegmentMaximization $DistanceSegments = null;

    protected ?SubSegmentMaximization $TimeSegments = null;

    /**
     * @var float[]
     */
    protected array $Distances = [];

    /**
     * @var int[]
     */
    protected array $Times = [];

    /**
     * @throws InvalidArgumentException
     */
    public function __construct(TrackSeries $trackdata)
    {
        if (! $trackdata->has(TrackSeries::TIME) || ! $trackdata->has(TrackSeries::DISTANCE)) {
            throw new InvalidArgumentException('Provided trackdata object must have time and distance array.');
        }

        $this->Trackdata = $trackdata;
    }

    /**
     * @param float[] $distances
     */
    public function setDistancesToAnalyze(array $distances): void
    {
        $this->Distances = $distances;
    }

    /**
     * @param int[] $times
     */
    public function setTimesToAnalyze(array $times): void
    {
        $this->Times = $times;
    }

    /**
     * @throws InvalidArgumentException if no distances have been configured via setDistancesToAnalyze()
     */
    public function findDistanceSegments(): void
    {
        if ($this->Distances === []) {
            throw new InvalidArgumentException('No activity distances configured; call setDistancesToAnalyze() first.');
        }

        [$timeAsDeltas, $distanceAsDeltas] = $this->computeDeltas();

        $this->DistanceSegments = new SubSegmentMaximization($timeAsDeltas, $distanceAsDeltas, $this->Distances);
        $this->DistanceSegments->minimize();
    }

    /**
     * @throws InvalidArgumentException if no times have been configured via setTimesToAnalyze()
     */
    public function findTimeSegments(): void
    {
        if ($this->Times === []) {
            throw new InvalidArgumentException('No activity times configured; call setTimesToAnalyze() first.');
        }

        [$timeAsDeltas, $distanceAsDeltas] = $this->computeDeltas();

        $this->TimeSegments = new SubSegmentMaximization($distanceAsDeltas, $timeAsDeltas, $this->Times);
        $this->TimeSegments->maximize();
    }

    /**
     * @return array{array<int|float>, array<int|float>} [timeAsDeltas, distanceAsDeltas]
     */
    private function computeDeltas(): array
    {
        $num = $this->Trackdata->num();
        $time = $this->Trackdata->time();
        $distance = $this->Trackdata->distance();
        $timeAsDeltas = [];
        $distanceAsDeltas = [];

        for ($i = 0; $i < $num; ++$i) {
            $timeAsDeltas[$i] = (float) ($time[$i] ?? 0) - (float) ($time[$i - 1] ?? 0);
            $distanceAsDeltas[$i] = (float) ($distance[$i] ?? 0) - (float) ($distance[$i - 1] ?? 0);
        }

        return [$timeAsDeltas, $distanceAsDeltas];
    }

    public function getDistanceSegments(): ?SubSegmentMaximization
    {
        return $this->DistanceSegments;
    }

    public function getTimeSegments(): ?SubSegmentMaximization
    {
        return $this->TimeSegments;
    }

    /**
     * @return float[]
     */
    public function getDistances(): array
    {
        return $this->Distances;
    }

    /**
     * @return int[]
     */
    public function getTimes(): array
    {
        return $this->Times;
    }
}
