<?php

/**
 * This file contains class::LapsManual
 * @package Runalyze\View\Activity\Plot
 */

namespace Runalyze\View\Activity\Plot;

use Runalyze\Activity\Distance;
use Runalyze\Model\Activity\Splits;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\Util\StringReader;
use Runalyze\View\Activity;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Plot for: manual laps
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Plot
 */
class LapsManual extends Laps
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        Activity\Context $context,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($context, $translator);
    }

    /**
     * Set key and title for this plot
     */
    protected function setKey()
    {
        $this->key = 'laps_manual';
        $this->title = $this->translator->trans('Manual Laps');
    }

    protected function loadData(Activity\Context $context)
    {
        $Splits = $context->activity()
            ->splits();

        if ($Splits->isEmpty() || $Splits->totalDistance() <= 0) {
            $this->Plot->raiseError($this->translator->trans('There are no manual laps.'));
            return;
        }

        $this->readDataFromSplits($Splits, ! $Splits->hasActiveLaps(2));

        $num = count($this->Data);

        $Reader = new StringReader($context->activity()->title());

        $this->demandedPace = $Reader->findDemandedPace();
        $this->achievedPace = array_sum($this->Data) / $num;

        $this->manipulateData($num);
    }

    protected function readDataFromSplits(Splits\Entity $splits, bool $showInactive)
    {
        foreach ($splits->asArray() as $split) {
            if (($showInactive || $split->isActive()) && $split->distance() > 0) {
                $this->Labels[] = round(new Distance($split->distance(), translator: $this->translator)->valueInPreferredUnit(), 2);
                $this->Data[] = $split->time() / $split->distance();
            }
        }
    }

    protected function manipulateData(int $num)
    {
        $distanceUnit = \Runalyze\Configuration::General($this->translator)->distanceUnitSystem()->distanceUnit();

        foreach ($this->Data as $key => $val) {
            if ($num > 35) {
                $this->Labels[$key] = [$key, round($this->Labels[$key], 1)];
            } elseif ($num >= 15) {
                $this->Labels[$key] = [$key, number_format($this->Labels[$key], 1, '.', '')];
            } elseif ($num > 10) {
                $this->Labels[$key] = [$key, $this->Labels[$key] . $distanceUnit];
            } else {
                $this->Labels[$key] = [$key, $this->Labels[$key] . ' ' . $distanceUnit];
            }

            $this->Data[$key] = $this->barValue((int) round($val));
        }

        $this->Plot->Data[] = [
            'label' => $this->title,
            'data' => $this->Data,
        ];
    }
}
