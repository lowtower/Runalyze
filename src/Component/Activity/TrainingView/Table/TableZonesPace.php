<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Table;

use App\Bridge\Activity\Calculation\PaceCalculator;
use App\Component\Activity\Data\TrackSeries;
use App\Component\Activity\PaceFormatter;
use App\Component\Activity\Tool\PaceZoneLabels;
use App\Component\Activity\Tool\PaceZones;
use App\Component\Activity\Tool\TrackdataDistribution;
use App\Component\Activity\Value\HeartRate;
use App\Component\Unit\PaceUnit;

/**
 * Display pace zones
 *
 * @author Hannes Christiansen
 */
class TableZonesPace extends TableZonesAbstract
{
    protected PaceUnit $paceUnit;

    private PaceZones $paceZones;

    /**
     * Get title for average
     */
    public function titleForAverage(): string
    {
        return $this->translator->trans('avg.') . "\u{A0}" . $this->translator->trans('HR');
    }

    protected function initData(): void
    {
        $this->paceUnit = $this->Context->sport()->paceUnit;
        $this->paceZones = new PaceZones($this->Context->sport()->paceZones);

        $Zones = $this->computeZones();
        $paceFormatter = new PaceFormatter($this->paceUnit);
        $labels = new PaceZoneLabels($this->paceZones, $paceFormatter, $this->translator);

        $settings = $this->viewSettings();
        $HR = new HeartRate(0, $settings->athlete(), $settings->heartRateUnit());

        foreach ($Zones as $zone => $Info) {
            if ($Info['time'] > parent::MINIMUM_TIME_IN_ZONE) {
                $HR->setBPM($Info['time'] > 0 ? $Info['hr'] / $Info['time'] : 0);

                $this->Data[] = [
                    'zone' => $this->paceZones->zones === [] ? $this->defaultLabel($zone, $paceFormatter) : $labels->label($zone),
                    'time' => $Info['time'],
                    'distance' => $Info['distance'],
                    'average' => $HR->inBPM() > 0 ? $HR->string() : '-',
                ];
            }
        }
    }

    /**
     * @return array<int, array{time: int|float, distance: int|float, hr: int|float}>
     */
    protected function computeZones(): array
    {
        $Zones = [];
        $SmoothTrackdata = clone $this->Context->trackdata();
        $SmoothTrackdata->set(TrackSeries::PACE, PaceCalculator::calculateSeriesInSections($SmoothTrackdata, PaceZones::SECTION_SIZE));
        $hasHR = $this->Context->trackdata()
            ->has(TrackSeries::HEARTRATE);

        $Distribution = new TrackdataDistribution(
            $SmoothTrackdata,
            TrackSeries::PACE,
            [TrackSeries::DISTANCE],
            $hasHR ? [TrackSeries::HEARTRATE] : []
        );
        $Data = $Distribution->data();

        foreach ($Distribution->histogram() as $paceInSeconds => $seconds) {
            $pace = $this->zoneFor((int) $paceInSeconds);

            if (! isset($Zones[$pace])) {
                $Zones[$pace] = [
                    'time' => $seconds,
                    'distance' => $Data[$paceInSeconds][TrackSeries::DISTANCE],
                    'hr' => $hasHR ? $Data[$paceInSeconds][TrackSeries::HEARTRATE] * $seconds : 0,
                ];
            } else {
                $Zones[$pace]['time'] += $seconds;
                $Zones[$pace]['distance'] += $Data[$paceInSeconds][TrackSeries::DISTANCE];
                $Zones[$pace]['hr'] += $hasHR ? $Data[$paceInSeconds][TrackSeries::HEARTRATE] * $seconds : 0;
            }
        }

        ksort($Zones, SORT_NUMERIC);

        return $Zones;
    }

    private function defaultLabel(int $paceInSeconds, PaceFormatter $paceFormatter): string
    {
        return $paceInSeconds === 0 ? $this->translator->trans('faster') : '> ' . $paceFormatter->format($paceInSeconds);
    }

    protected function zoneFor(int $paceInSeconds): int
    {
        if ($this->paceZones->zones !== []) {
            return $this->paceZones->indexFor($paceInSeconds);
        }

        if ($paceInSeconds === 0) {
            return 0;
        }

        $value = $this->paceUnit->fromBaseUnit($paceInSeconds);
        if ($this->paceUnit->isTimeFormat()) {
            return (int) round($this->paceUnit->toBaseUnit(30 * floor($value / 30)));
        }

        return $value < 1.0 ? 0 : (int) $this->paceUnit->toBaseUnit(floor($value));
    }
}
