<?php

declare(strict_types=1);

/**
 * This file contains class::TableZonesPace
 * @package Runalyze\DataObjects\Training\View
 */

use Runalyze\Activity\HeartRate;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\PaceFormatter;
use Runalyze\Calculation\Activity\PaceSmoother;
use Runalyze\Calculation\Distribution\TimeSeriesForTrackdata;
use Runalyze\Metrics\Velocity\Unit\AbstractPaceInTimeFormatUnit;
use Runalyze\Metrics\Velocity\Unit\AbstractPaceUnit;
use Runalyze\Model\Trackdata;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Display pace zones
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View
 */
class TableZonesPace extends TableZonesAbstract
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ActivityPresentationContext $Context,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($Context, $translator);
    }

    /**
     * Step size to smooth pace date
     */
    public const int STEP_SIZE = 10;

    protected AbstractPaceUnit $paceUnit;

    /**
     * Get title for average
     */
    public function titleForAverage(): string
    {
        return $this->translator->trans('avg.') . '&nbsp;' . $this->translator->trans('HR');
    }

    protected function initData(): void
    {
        $this->paceUnit = $this->Context->sport()->getSpeedUnit();

        $Zones = $this->computeZones();
        $paceFormatter = new PaceFormatter($this->paceUnit);

        $settings = $this->viewSettings();
        $HR = new HeartRate(0, $settings->athlete(), $this->translator, $settings->heartRateUnit());

        foreach ($Zones as $paceInSeconds => $Info) {
            if ($Info['time'] > parent::MINIMUM_TIME_IN_ZONE) {
                $HR->setBPM($Info['time'] > 0 ? $Info['hr'] / $Info['time'] : 0);

                $this->Data[] = [
                    'zone' => $paceInSeconds == 0 ? $this->translator->trans('faster') : '&gt; ' . $paceFormatter->format($paceInSeconds),
                    'time' => $Info['time'],
                    'distance' => $Info['distance'],
                    'average' => $HR->inBPM() > 0 ? $HR->string() : '-',
                ];
            }
        }
    }

    protected function computeZones(): array
    {
        // TODO
        // - move this a calculation class
        // - make zones configurable
        $Zones = [];
        $SmoothTrackdata = clone $this->Context->trackdata();
        $Smoother = new PaceSmoother($SmoothTrackdata, true, $this->translator);
        $SmoothTrackdata->set(Trackdata\Entity::PACE, $Smoother->smooth(self::STEP_SIZE, PaceSmoother::MODE_STEP));
        $hasHR = $this->Context->trackdata()
            ->has(Trackdata\Entity::HEARTRATE);

        $Distribution = new TimeSeriesForTrackdata(
            $SmoothTrackdata,
            Trackdata\Entity::PACE,
            [Trackdata\Entity::DISTANCE],
            $hasHR ? [Trackdata\Entity::HEARTRATE] : []
        );
        $Data = $Distribution->data();

        foreach ($Distribution->histogram() as $paceInSeconds => $seconds) {
            $pace = $this->zoneFor($paceInSeconds);

            if (! isset($Zones[$pace])) {
                $Zones[$pace] = [
                    'time' => $seconds,
                    'distance' => $Data[$paceInSeconds][Trackdata\Entity::DISTANCE],
                    'hr' => $hasHR ? $Data[$paceInSeconds][Trackdata\Entity::HEARTRATE] * $seconds : 0,
                ];
            } else {
                $Zones[$pace]['time'] += $seconds;
                $Zones[$pace]['distance'] += $Data[$paceInSeconds][Trackdata\Entity::DISTANCE];
                $Zones[$pace]['hr'] += $hasHR ? $Data[$paceInSeconds][Trackdata\Entity::HEARTRATE] * $seconds : 0;
            }
        }

        ksort($Zones, SORT_NUMERIC);

        return $Zones;
    }

    protected function zoneFor(int $paceInSeconds): int
    {
        if ($paceInSeconds === 0) {
            return 0;
        }

        $value = $this->paceUnit->fromBaseUnit($paceInSeconds);
        if ($this->paceUnit instanceof AbstractPaceInTimeFormatUnit) {
            return (int) round($this->paceUnit->toBaseUnit(30 * floor($value / 30)));
        }

        return $value < 1.0 ? 0 : (int) $this->paceUnit->toBaseUnit(floor($value));
    }
}
