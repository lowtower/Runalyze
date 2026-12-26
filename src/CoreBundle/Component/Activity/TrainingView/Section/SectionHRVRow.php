<?php

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\HrvSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Tool\HrvStatistics;
use Runalyze\Bundle\CoreBundle\Component\Activity\Tool\RrIntervals;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box\BoxedValue;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollector;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\HrvChartFactory;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\PoincareChartFactory;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\TrackChartData;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\TrackMetricChartFactory;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Row: HRV
 *
 * @author Hannes Christiansen
 */
class SectionHRVRow extends TrainingViewSectionRowTabbedPlot
{
    public function __construct(
        ActivityPresentationContext $Context,
        private readonly TranslatorInterface $translator
    ) {
        parent::__construct($Context);
    }

    protected function setContent(): void
    {
        $this->addBoxesForHRVstatistics();
    }

    /**
     * Set content right
     */
    protected function setRightContent(): void
    {
        if ($this->Context->hrv()->has(HrvSeries::DATA)) {
            [$intervals, $differences] = new HrvChartFactory($this->translator)->create(
                $this->Context->activity()->id(),
                $this->Context->hrv(),
                $this->Context->trackdata()->time()
            );
            $this->addRightContent('hrv', $this->translator->trans('R-R intervals'), $intervals);
            $this->addRightContent('hrv-sd', $this->translator->trans('Successive differences'), $differences);
            $this->addRightContent('hrvpoincare', $this->translator->trans('Poincaré plot'), new PoincareChartFactory($this->translator)->create($this->Context->activity()->id(), $this->Context->hrv()));
        }

        // #TSC show respiration-rate, if available; it's not part of the HVR table, but on Fenix its only
        // available/tracked if the HRM sensor run is used
        if ($this->Context->hasTrackdata() && $this->Context->trackdata()->has(TrackSeries::RESPIRATION_RATE)) {
            $this->addRightContent('respirationrate', $this->translator->trans('Atemfrequenz'), new TrackMetricChartFactory($this->translator)->createRespirationRate(
                $this->Context->activity()->id(),
                new DataCollector($this->Context->trackdata(), TrackSeries::RESPIRATION_RATE, activityView: $this->Context->activityPlotSettings()),
                $this->Context->viewSettings()->distanceUnitSystem(),
                $this->Context->activityPlotSettings()->shouldSmoothCurves(),
                new TrackChartData($this->translator)->routeDistance($this->Context)
            ));
        }
    }

    /**
     * Add cadence and power
     */
    protected function addBoxesForHRVstatistics(): void
    {
        $rrIntervals = new RrIntervals($this->Context->hrv()->data());
        $statistics = new HrvStatistics($rrIntervals->intervals);

        $boxes = [
            new BoxedValue(number_format(log($statistics->rmssd), 1), '', 'lnRMSSD'),
            new BoxedValue((string) round($statistics->mean), 'ms', $this->translator->trans('avg.') . ' ' . $this->translator->trans('R-R interval')),
            new BoxedValue((string) round($statistics->rmssd), 'ms', 'RMSSD'),
            new BoxedValue((string) round($statistics->sdsd), 'ms', 'SDSD'),
            new BoxedValue((string) round($statistics->sdnn), 'ms', 'SDNN'),
            new BoxedValue($statistics->sdann > 0 ? (string) round($statistics->sdann) : '-', 'ms', '5 min-SDANN'),
            new BoxedValue(number_format($statistics->pnn50 * 100, 1), '%', 'pNN50'),
            new BoxedValue(number_format($statistics->pnn20 * 100, 1), '%', 'pNN20'),
            new BoxedValue(number_format($rrIntervals->anomalies * 100, 1), '%', $this->translator->trans('Anomalies')),
        ];

        // #TSC add respiration rate if available (its not direct a HRV value)
        if ($this->Context->activity()->avgRespirationRate() > 0) {
            $boxes[] = new Box\RespirationRate($this->Context);
        }

        foreach ($boxes as $box) {
            $box->defineAsFloatingBlock('w50');
            $this->BoxedValues[] = $box;
        }
    }
}
