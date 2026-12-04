<?php

/**
 * This file contains class::SectionHRVRow
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Calculation\HRV\Calculator;
use Runalyze\Model\HRV;
use Runalyze\Model\Trackdata;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity;
use Runalyze\View\Activity\Box;
use Runalyze\View\Activity\Context;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Row: HRV
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionHRVRow extends TrainingViewSectionRowTabbedPlot
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?Context $Context = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($Context);
    }

    protected function setContent()
    {
        $this->addBoxesForHRVstatistics();
    }

    /**
     * Set content right
     */
    protected function setRightContent()
    {
        if ($this->Context->hrv()->has(HRV\Entity::DATA)) {
            $this->addRightContent('hrv', $this->translator->trans('R-R intervals'), new Activity\Plot\HRV($this->Context, $this->translator));
            $this->addRightContent('hrv-sd', $this->translator->trans('Successive differences'), new Activity\Plot\HRVdifferences($this->Context, $this->translator));
            $this->addRightContent('hrvpoincare', $this->translator->trans('Poincaré plot'), new Activity\Plot\HRVPoincare($this->Context, $this->translator));
        }

        // #TSC show respiration-rate, if available; it's not part of the HVR table, but on Fenix its only
        // available/tracked if the HRM sensor run is used
        if ($this->Context->hasTrackdata() && $this->Context->trackdata()->has(Trackdata\Entity::RESPIRATION_RATE)) {
            $this->addRightContent('respirationrate', $this->translator->trans('Atemfrequenz'), new Activity\Plot\RespirationRate($this->Context, $this->translator));
        }
    }

    /**
     * Add cadence and power
     */
    protected function addBoxesForHRVstatistics()
    {
        $Calculator = new Calculator($this->Context->hrv());
        $Calculator->calculate();

        $boxes = [
            new BoxedValue(number_format(log($Calculator->RMSSD()), 1), '', 'lnRMSSD'),
            new BoxedValue((string) round($Calculator->mean()), 'ms', $this->translator->trans('avg.') . ' ' . $this->translator->trans('R-R interval')),
            new BoxedValue((string) round($Calculator->RMSSD()), 'ms', 'RMSSD'),
            new BoxedValue((string) round($Calculator->SDSD()), 'ms', 'SDSD'),
            new BoxedValue((string) round($Calculator->SDNN()), 'ms', 'SDNN'),
            new BoxedValue($Calculator->SDANN() > 0 ? round($Calculator->SDANN()) : '-', 'ms', '5 min-SDANN'),
            new BoxedValue(number_format($Calculator->pNN50() * 100, 1), '%', 'pNN50'),
            new BoxedValue(number_format($Calculator->pNN20() * 100, 1), '%', 'pNN20'),
            new BoxedValue(number_format($Calculator->percentageAnomalies() * 100, 1), '%', $this->translator->trans('Anomalies')),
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
