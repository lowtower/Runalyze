<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Laps;

use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\RouteSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\RouteSeriesLoop;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\SwimSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\SwimSeriesLoop;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeriesLoop;
use Runalyze\Bundle\CoreBundle\Component\Activity\ElevationDistanceModifier;
use Runalyze\Bundle\CoreBundle\Component\Activity\ElevationProfileCalculator;
use Runalyze\Bundle\CoreBundle\Component\Activity\StrokeType;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Duration;
use Runalyze\Bundle\CoreBundle\Component\Running\DanielsGilbertFormula;
use Symfony\Contracts\Translation\TranslatorInterface;

final class LapCalculator
{
    /**
     * @var list<float|int>
     */
    private array $Distances = [];

    /**
     * @var list<float|int>
     */
    private array $Times = [];

    private TrackSeriesLoop $TrackdataLoop;

    private ?RouteSeriesLoop $RouteLoop = null;

    private ?SwimSeriesLoop $SwimdataLoop = null;

    private bool $CalculateAdditionalValues = false;

    public function __construct(
        private readonly Laps $Laps,
        private readonly TranslatorInterface $translator
    ) {}

    public function calculateAdditionalValues(bool $flag = true): void
    {
        $this->CalculateAdditionalValues = $flag;
    }

    /**
     * @param list<float|int> $lapDistances [km]
     * @throws \InvalidArgumentException if the distances are not ascending
     */
    public function setDistances(array $lapDistances): void
    {
        if (! self::isSorted($lapDistances)) {
            throw new \InvalidArgumentException('Calculator needs sorted array of distances');
        }

        $this->Distances = $lapDistances;
        $this->Times = [];
    }

    /**
     * @param list<float|int> $lapTimes [s]
     * @throws \InvalidArgumentException if the times are not ascending
     */
    public function setTimes(array $lapTimes): void
    {
        if (! self::isSorted($lapTimes)) {
            throw new \InvalidArgumentException('Calculator needs sorted array of times');
        }

        $this->Distances = [];
        $this->Times = $lapTimes;
    }

    public function calculateFrom(TrackSeries $trackdata, ?RouteSeries $route = null, ?SwimSeries $swimdata = null): void
    {
        $this->TrackdataLoop = new TrackSeriesLoop($trackdata);
        $this->RouteLoop = $route instanceof RouteSeries ? new RouteSeriesLoop($route) : null;
        $this->SwimdataLoop = $swimdata instanceof SwimSeries ? new SwimSeriesLoop($swimdata) : null;

        if ($this->Distances !== []) {
            $this->readLapsFromDistances();
        } else {
            $this->readLapsFromTimes();
        }

        if (! $this->TrackdataLoop->isAtEnd()) {
            $this->finish();
        }
    }

    private function readLapsFromDistances(): void
    {
        $previous = 0.0;

        foreach ($this->Distances as $kilometer) {
            if ($kilometer > $previous) {
                $this->moveToDistance((float) $kilometer);
                $this->readLap();
            }

            $previous = $kilometer;
        }
    }

    private function readLapsFromTimes(): void
    {
        $len = count($this->Times) - 1;

        foreach ($this->Times as $i => $seconds) {
            if ($i == $len) {
                // #TSC in some cases we are at the last split-lap, but the "move" "has a further" (1 sec-) lap; so go NOW to the end
                $this->goToEnd();
            } else {
                $this->moveToTime((int) $seconds);
            }

            $this->readLap();
        }
    }

    /**
     * @param string $string comma-separated distances [km], a leading "+" means that they are the lengths of the laps
     * @return list<float> empty if the distances are not ascending
     */
    public static function getDistancesFromString(string $string): array
    {
        return self::boundariesFromString($string, static fn (string $distance): float => (float) $distance);
    }

    /**
     * @param string $string comma-separated times, a leading "+" means that they are the durations of the laps, "5'" means 5 minutes
     * @return list<float> empty if the times are not ascending
     */
    public static function getTimesFromString(string $string): array
    {
        return self::boundariesFromString(
            str_replace("'", ':00', $string),
            static fn (string $time): float => new Duration($time)->seconds()
        );
    }

    /**
     * @param callable(string): float $parse
     * @return list<float>
     */
    private static function boundariesFromString(string $string, callable $parse): array
    {
        $values = array_map($parse, explode(',', ltrim($string, '+')));

        if (str_starts_with($string, '+')) {
            $sum = 0.0;
            $values = array_map(static function (float $value) use (&$sum): float {
                return $sum += $value;
            }, $values);
        }

        return self::isSorted($values) ? $values : [];
    }

    private function readLap(): void
    {
        $Lap = new Lap(
            $this->TrackdataLoop->difference(TrackSeries::TIME),
            $this->TrackdataLoop->difference(TrackSeries::DISTANCE),
            translator: $this->translator,
            settings: $this->Laps->viewSettings()
        );

        $Lap->setTrackDuration($this->TrackdataLoop->time());
        $Lap->setTrackDistance($this->TrackdataLoop->distance());
        $Lap->setHR($this->TrackdataLoop->average(TrackSeries::HEARTRATE), $this->TrackdataLoop->max(TrackSeries::HEARTRATE));
        $this->addElevationFor($Lap);
        $this->calculateAdditionalValuesFor($Lap);

        $this->Laps->add($Lap);
    }

    private function addElevationFor(Lap $Lap): void
    {
        if (! $this->RouteLoop instanceof RouteSeriesLoop) {
            return;
        }

        $settings = $this->Laps->viewSettings();
        $Calculator = new ElevationProfileCalculator(
            $this->RouteLoop->sliceElevation(),
            $settings->elevationCalculationMethod(),
            $settings->elevationCalculationThreshold()
        );
        $Calculator->calculate();

        $Lap->setElevation($Calculator->elevationUp(), $Calculator->elevationDown());
    }

    private function calculateAdditionalValuesFor(Lap $Lap): void
    {
        if (! $this->CalculateAdditionalValues) {
            return;
        }

        $AdditionalData = [];
        /** @var TrackSeries $SlicedTrackdata */
        $SlicedTrackdata = $this->TrackdataLoop->sliceObject();
        $this->addTrackdataAveragesToDataFrom($SlicedTrackdata, $AdditionalData);

        if ($this->SwimdataLoop instanceof SwimSeriesLoop) {
            $SlicedSwimdata = $this->SwimdataLoop->sliceObject();
            /** @var SwimSeries $SlicedSwimdata */
            $this->addSwimmdataAveragesToDataFrom($SlicedSwimdata, $AdditionalData);
        }

        $this->addVO2maxToDataFrom($Lap, $AdditionalData);

        $Lap->setAdditionalValues($AdditionalData);
    }

    /**
     * @param array<string, mixed> $AdditionalData
     */
    private function addTrackdataAveragesToDataFrom(TrackSeries $Object, array &$AdditionalData): void
    {
        $KeysToAverage = [
            ActivityDetails::CADENCE => TrackSeries::CADENCE,
            ActivityDetails::STRIDE_LENGTH => TrackSeries::STRIDE_LENGTH,
            ActivityDetails::GROUNDCONTACT => TrackSeries::GROUNDCONTACT,
            ActivityDetails::GROUNDCONTACT_BALANCE => TrackSeries::GROUNDCONTACT_BALANCE,
            ActivityDetails::VERTICAL_OSCILLATION => TrackSeries::VERTICAL_OSCILLATION,
            ActivityDetails::VERTICAL_RATIO => TrackSeries::VERTICAL_RATIO,
            ActivityDetails::POWER => TrackSeries::POWER,
        ];

        $NewLoop = new TrackSeriesLoop($Object);
        $NewLoop->goToEnd();

        foreach ($KeysToAverage as $objectKey => $trackdataKey) {
            if ($Object->has($trackdataKey)) {
                $AdditionalData[$objectKey] = $NewLoop->average($trackdataKey);
            }
        }
    }

    /**
     * #TSC add swim-data for the laps-popup.
     * @param array<string, mixed> $AdditionalData
     */
    private function addSwimmdataAveragesToDataFrom(SwimSeries $Object, array &$AdditionalData): void
    {
        $KeysToAverage = [
            SwimSeries::STROKE => SwimSeries::STROKE,
            SwimSeries::SWOLF => SwimSeries::SWOLF,
            SwimSeries::SWOLFCYCLES => SwimSeries::SWOLFCYCLES,
        ];

        $NewLoop = new SwimSeriesLoop($Object);

        // have we stroke-type and therefore rest lanes?
        if ($Object->has(SwimSeries::STROKETYPE)) {
            // first determine the lanes
            $st = 0;
            while (! $NewLoop->isAtEnd()) {
                if ($NewLoop->current(SwimSeries::STROKETYPE) != StrokeType::Break->value) {
                    // number of lanes of a lap
                    $st++;
                }

                $NewLoop->nextStep();
            }

            if ($NewLoop->current(SwimSeries::STROKETYPE) != StrokeType::Break->value) {
                $st++;
            }

            $AdditionalData['lanes'] = $st; // number of lanes

            $NewLoop->reset();
            $NewLoop->goToEnd();

            // calculate stroke...swolf
            if ($st > 0) {
                foreach ($KeysToAverage as $objectKey => $dataKey) {
                    if ($Object->has($dataKey)) {
                        $AdditionalData[$objectKey] = round($NewLoop->sum($dataKey) / $st);
                    }
                }
            }
        } else {
            // no rest lanes can be determine...so calculate without rest determination
            $NewLoop->goToEnd();

            // first determine the lanes
            if ($Object->has(SwimSeries::STROKE)) {
                # $AdditionalData['lanes'] = $NewLoop->num(SwimSeries::STROKE);
                $AdditionalData['lanes'] = $NewLoop->num();
            }

            // calculate stroke...swolf
            foreach ($KeysToAverage as $objectKey => $dataKey) {
                if ($Object->has($dataKey)) {
                    $AdditionalData[$objectKey] = $NewLoop->average($dataKey);
                }
            }
        }

        if ($Object->has(SwimSeries::STROKE)) {
            $AdditionalData[ActivityDetails::TOTAL_STROKES] = $NewLoop->sum(SwimSeries::STROKE);
        }
    }

    /**
     * @param array<string, mixed> $AdditionalData
     */
    private function addVO2maxToDataFrom(Lap $Lap, array &$AdditionalData): void
    {
        $settings = $this->Laps->viewSettings();
        $distance = $Lap->distance()->kilometer();

        if ($settings->useElevationCorrection() && $Lap->hasElevation()) {
            $modifier = new ElevationDistanceModifier(
                $distance,
                $Lap->elevationUp(),
                $Lap->elevationDown(),
                $settings->additionalDistancePerPositiveElevation(),
                $settings->additionalDistancePerNegativeElevation()
            );
            $distance = $modifier->correctedDistance();
        }

        $heartRate = $Lap->HRavg()->inHRmax();
        if ($heartRate === null) {
            return;
        }

        $vo2max = round(new DanielsGilbertFormula()->estimateFromHeartRate($distance, (int) $Lap->duration()->seconds(), $heartRate / 100), 2);

        if ($vo2max > 0.0) {
            $AdditionalData[ActivityDetails::VO2MAX] = $vo2max;
        }
    }

    private function moveToDistance(float $kilometer): void
    {
        $this->TrackdataLoop->moveToDistance($kilometer);

        if ($this->RouteLoop instanceof RouteSeriesLoop) {
            $this->RouteLoop->goToIndex($this->TrackdataLoop->index());
        }

        if ($this->SwimdataLoop instanceof SwimSeriesLoop) {
            $this->SwimdataLoop->goToIndex($this->TrackdataLoop->index());
        }
    }

    private function moveToTime(int $seconds): void
    {
        $this->TrackdataLoop->moveToTime($seconds);

        if ($this->RouteLoop instanceof RouteSeriesLoop) {
            $this->RouteLoop->goToIndex($this->TrackdataLoop->index());
        }

        if ($this->SwimdataLoop instanceof SwimSeriesLoop) {
            $this->SwimdataLoop->goToIndex($this->TrackdataLoop->index());
        }
    }

    private function goToEnd(): void
    {
        $this->TrackdataLoop->goToEnd();

        if ($this->RouteLoop instanceof RouteSeriesLoop) {
            $this->RouteLoop->goToEnd();
        }

        if ($this->SwimdataLoop instanceof SwimSeriesLoop) {
            $this->SwimdataLoop->goToEnd();
        }
    }

    private function finish(): void
    {
        $this->goToEnd();
        $this->readLap();
    }

    /**
     * @param list<float|int> $data
     */
    private static function isSorted(array $data): bool
    {
        $sorted = $data;
        sort($sorted);

        return $sorted === $data;
    }
}
