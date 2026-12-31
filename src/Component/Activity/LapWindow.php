<?php

namespace App\Component\Activity;

use App\Component\Activity\Laps\LapCalculator;
use App\Component\Activity\Laps\Laps;
use App\Component\Activity\Value\Duration;
use App\Component\Configuration\Parameter\DistanceUnitSystem;
use App\Component\Unit\PaceUnit;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Window for detailed laps info
 *
 * @author Hannes Christiansen
 */
class LapWindow
{
    public const float HANDMADE_LIMIT_TIME = 10.0;

    public const float HANDMADE_LIMIT_DISTANCE = 0.2;

    protected Laps $Laps;

    /**
     * Lap distance
     * @var mixed
     */
    protected $LapDistance = 0;

    /**
     * Lap time
     * @var mixed
     */
    protected $LapTime = 0;

    /**
     * Demanded time
     */
    protected Duration $DemandedTime;

    /**
     * Demanded pace
     */
    protected float $demandedSecondsPerKilometer = 0.0;

    /**
     * @var list<int|float>
     */
    protected array $ManualDistances = [];

    /**
     * @var list<int|float>
     */
    protected array $ManualTimes = [];

    public function __construct(
        protected ActivityPresentationContext $Context,
        private readonly LapWindowOptions $options,
        private readonly string $formAction,
        private readonly TranslatorInterface $translator
    ) {
        $this->DemandedTime = new Duration();
        $this->applyOptions();
        $this->constructLaps();
    }

    private function distanceUnit(): DistanceUnitSystem
    {
        return $this->Context->viewSettings()->distanceUnitSystem();
    }

    /**
     * @return float [km]
     */
    protected function distanceToKm(float $valueInPreferredUnit): float
    {
        if ($this->distanceUnit()->isImperial()) {
            return $valueInPreferredUnit / DistanceUnitSystem::MILE_MULTIPLIER;
        }

        return $valueInPreferredUnit;
    }

    private function applyOptions(): void
    {
        $distance = (float) $this->options->distance;
        if ($distance > 0) {
            $this->LapDistance = min($this->Context->trackdata()->totalDistance(), $this->distanceToKm($distance));
        }

        if ($this->options->time !== '') {
            $Time = new Duration($this->options->time);
            $this->LapTime = min($this->Context->trackdata()->totalTime(), $Time->seconds());
        }

        if ($this->options->demandedTime !== '') {
            $this->DemandedTime = new Duration($this->options->demandedTime);

            if ($this->LapDistance > 0) {
                $this->demandedSecondsPerKilometer = $this->DemandedTime->seconds() / $this->LapDistance;
            }
        } elseif ($this->LapDistance > 0) {
            $this->DemandedTime = new Duration($this->Context->trackdata()->totalTime() / $this->Context->trackdata()->totalDistance() * $this->LapDistance);
            $this->demandedSecondsPerKilometer = $this->DemandedTime->seconds() / $this->LapDistance;
        }

        if ($this->options->demandedPace !== '') {
            $this->demandedSecondsPerKilometer = new Duration($this->options->demandedPace)->seconds();
            $this->DemandedTime = new Duration($this->LapDistance * round($this->demandedSecondsPerKilometer));
        } elseif (round($this->demandedSecondsPerKilometer) === 0.0) {
            $activity = $this->Context->activity();
            $this->demandedSecondsPerKilometer = $activity->distance() > 0.0 ? $activity->duration() / $activity->distance() : 0.0;
        }

        if ($this->options->manualDistances !== '') {
            $this->ManualDistances = LapCalculator::getDistancesFromString($this->options->manualDistances);

            if ($this->distanceUnit()->isImperial()) {
                $this->ManualDistances = array_map(
                    $this->distanceToKm(...),
                    $this->ManualDistances
                );
            }
        }

        if ($this->options->manualTimes !== '') {
            $this->ManualTimes = LapCalculator::getTimesFromString($this->options->manualTimes);
        }
    }

    protected function handmadeLapsDiffer(): bool
    {
        if ($this->Context->activity()->splits()->isEmpty()) {
            return false;
        }

        return $this->handmadeLapsTimeDiffers() && $this->handmadeLapsDistanceDiffers();
    }

    protected function handmadeLapsTimeDiffers(): bool
    {
        return abs($this->Context->trackdata()->totalTime() - $this->Context->activity()->splits()->getTotalDuration()) > self::HANDMADE_LIMIT_TIME;
    }

    protected function handmadeLapsDistanceDiffers(): bool
    {
        return abs($this->Context->trackdata()->totalDistance() - $this->Context->activity()->splits()->getTotalDistance()) > self::HANDMADE_LIMIT_DISTANCE;
    }

    /**
     * Calculate values
     */
    protected function constructLaps(): void
    {
        $this->Laps = new Laps($this->translator, $this->Context->viewSettings());
        $this->Laps->enableCalculationOfAdditionalValues();

        if (
            $this->ManualDistances === [] && $this->LapDistance == 0
            && $this->ManualTimes === [] && $this->LapTime == 0
            && ! $this->Context->activity()
                ->splits()
                ->isEmpty()
        ) {
            $this->constructLapsFromSplits();
        } else {
            $this->constructLapsFromTrackdata();
        }
    }

    /**
     * Construct laps from splits object
     */
    protected function constructLapsFromSplits(): void
    {
        if ($this->handmadeLapsDiffer() && ! $this->options->calculateForSplits) {
            $this->Laps->readFrom($this->Context->activity()->splits());
            return;
        }

        if ($this->handmadeLapsTimeDiffers()) {
            $this->constructLapsFromSplitsDistances();
        } else {
            $this->constructLapsFromSplitsTimes();
        }

        $num = $this->Laps->num();

        foreach ($this->Context->activity()->splits() as $i => $split) {
            if ($i < $num) {
                $this->Laps->at($i)
                    ->setMode($split->getIntensity());
            }
        }
    }

    /**
     * Construct laps from splits object by distances
     */
    protected function constructLapsFromSplitsDistances(): void
    {
        $Distances = [];
        $sum = 0;

        foreach ($this->Context->activity()->splits() as $split) {
            $Distances[] = $split->getDistance() + $sum;
            $sum += $split->getDistance();
        }

        $this->Laps->calculateFrom($Distances, $this->Context->trackdata(), $this->Context->hasRoute() ? $this->Context->route() : null);
    }

    /**
     * Construct laps from splits object by times
     */
    protected function constructLapsFromSplitsTimes(): void
    {
        $Times = [];
        $sum = 0;

        foreach ($this->Context->activity()->splits() as $split) {
            $Times[] = $split->getDuration() + $sum;
            $sum += $split->getDuration();
        }

        // The recorded time may exceed the splits by a few seconds, which belong to the last split.
        array_pop($Times);
        $Times[] = max($sum, $this->Context->trackdata()->totalTime());

        $this->Laps->calculateFromTimes($Times, $this->Context->trackdata(), $this->Context->hasRoute() ? $this->Context->route() : null, $this->Context->swimdata());
    }

    protected function constructLapsFromTrackdata(): void
    {
        if ($this->ManualTimes !== [] || $this->LapTime != 0) {
            $this->constructLapsFromTrackdataByTimes();
        } else {
            $this->constructLapsFromTrackdataByDistances();
        }
    }

    protected function constructLapsFromTrackdataByTimes(): void
    {
        $Times = $this->ManualTimes;

        if ($Times === []) {
            if ($this->LapTime == 0) {
                $this->LapTime = 300;
            }

            $LastStep = $this->LapTime * floor($this->Context->trackdata()->totalTime() / $this->LapTime);

            if ($LastStep <= $this->LapTime) {
                $Times = [$this->LapTime];
            } else {
                $Times = range($this->LapTime, $LastStep, $this->LapTime);
            }
        }

        $this->Laps->calculateFromTimes($Times, $this->Context->trackdata(), $this->Context->hasRoute() ? $this->Context->route() : null);
    }

    protected function constructLapsFromTrackdataByDistances(): void
    {
        $Distances = $this->ManualDistances;

        if ($Distances === []) {
            if ($this->LapDistance == 0) {
                $this->LapDistance = $this->distanceUnit()->distanceToKmFactor();
            }

            $LastStep = $this->LapDistance * floor($this->Context->trackdata()->totalDistance() / $this->LapDistance);

            if ($LastStep <= $this->LapDistance) {
                $Distances = [$this->LapDistance];
            } else {
                $Distances = range($this->LapDistance, $LastStep, $this->LapDistance);
            }
        }

        $this->Laps->calculateFrom($Distances, $this->Context->trackdata(), $this->Context->hasRoute() ? $this->Context->route() : null);
    }

    /**
     * @return array<string, mixed>
     */
    public function templateData(): array
    {
        $hasHandmadeSplits = ! $this->Context->activity()->splits()->isEmpty();

        return [
            'title' => $this->Context->titleWithComment(),
            'action' => $this->formAction,
            'activity_id' => $this->Context->activity()->id(),
            'options' => $this->options,
            'distance' => $this->options->distance ?? ($hasHandmadeSplits ? '' : '1'),
            'distance_unit' => $this->distanceUnit()->distanceUnit(),
            'pace_unit' => PaceUnit::SecondsPerKilometer->getAppendix(),
            'has_handmade_splits' => $hasHandmadeSplits,
            'handmade_laps_differ' => $hasHandmadeSplits && $this->handmadeLapsDiffer(),
            'table' => $this->createTable()->templateData($this->options->sort, $this->options->ascending, $this->options->showInactive),
        ];
    }

    private function createTable(): LapWindowTable
    {
        $Table = new LapWindowTable(
            $this->Laps,
            $this->DemandedTime,
            $this->demandedSecondsPerKilometer,
            $this->Context->sport()->paceUnit,
            $this->Context->sport()
                ->internalSport,
            $this->translator,
            $this->Context->activity()
                ->splitsAdditional()
        );

        $activity = $this->Context->activity();
        $Table->setAverage(
            PaceFormatter::secondsPerKilometer($activity->duration(), $activity->distance() ?? 0.0),
            $this->LapDistance > 0
                ? new Duration($this->Context->trackdata()->totalTime() / $this->Context->trackdata()->totalDistance() * $this->LapDistance)
                : null
        );

        return $Table;
    }
}
