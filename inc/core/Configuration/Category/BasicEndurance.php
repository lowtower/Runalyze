<?php

declare(strict_types=1);

/**
 * This file contains class::BasicEndurance
 * @package Runalyze\Configuration\Category
 */

namespace Runalyze\Configuration\Category;

use Runalyze\Calculation\BasicEndurance as CalculationBasicEndurance;
use Runalyze\Configuration\Fieldset;
use Runalyze\Configuration\Messages;
use Runalyze\Metrics\Distance\Unit\Kilometer;
use Runalyze\Parameter\FloatingPoint;
use Runalyze\Parameter\Integer;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Configuration category: basic endurance
 * @author Hannes Christiansen
 * @package Runalyze\Configuration\Category
 */
class BasicEndurance extends \Runalyze\Configuration\Category
{
    /**
     * Flag: recalculation triggered?
     */
    private static bool $TRIGGERED = false;

    /**
     * Internal key
     */
    protected function key(): string
    {
        return 'basic-endurance';
    }

    protected function createHandles()
    {
        $this->createHandle('BE_MIN_KM_FOR_LONGJOG', new Integer(13));
        $this->createHandle('BE_DAYS_FOR_LONGJOGS', new Integer(70));
        $this->createHandle('BE_DAYS_FOR_WEEK_KM', new Integer(182));
        $this->createHandle('BE_DAYS_FOR_WEEK_KM_MIN', new Integer(70));
        $this->createHandle('BE_PERCENTAGE_WEEK_KM', new FloatingPoint(0.67));
    }

    /**
     * @return int
     */
    public function minKmForLongjog(): mixed
    {
        return $this->get('BE_MIN_KM_FOR_LONGJOG');
    }

    /**
     * @return int
     */
    public function daysForLongjogs(): mixed
    {
        return $this->get('BE_DAYS_FOR_LONGJOGS');
    }

    /**
     * @return int
     */
    public function daysForWeekKm(): mixed
    {
        return $this->get('BE_DAYS_FOR_WEEK_KM');
    }

    /**
     * Days for week km (min)
     * @return int
     */
    public function daysForWeekKmMin(): mixed
    {
        return $this->get('BE_DAYS_FOR_WEEK_KM_MIN');
    }

    /**
     * @return float
     */
    public function percentageWeekKm(): mixed
    {
        return $this->get('BE_PERCENTAGE_WEEK_KM');
    }

    public function percentageLongjogs(): float
    {
        return 1 - $this->percentageWeekKm();
    }

    public function Fieldset(bool $legacy = true): \Runalyze\Configuration\Fieldset
    {
        $Fieldset = new Fieldset($this->translator->trans('Marathon shape'), $legacy, $this->translator);
        $Fieldset->addHandle($this->handle('BE_MIN_KM_FOR_LONGJOG'), [
            'label' => $this->translator->trans('Minimal distance for longjogs'),
            'tooltip' => $this->translator->trans('Every run above this distance will be rated.'),
            'unit' => new Kilometer()->getAppendix(),
        ]);
        $Fieldset->addHandle($this->handle('BE_DAYS_FOR_LONGJOGS'), [
            'label' => $this->translator->trans('Days for longjogs'),
            'tooltip' => $this->translator->trans('Number of days to look at for longjog goal.'),
        ]);
        $Fieldset->addHandle($this->handle('BE_DAYS_FOR_WEEK_KM'), [
            'label' => $this->translator->trans('Days for week kilometer'),
            'tooltip' => $this->translator->trans('Number of days to look at for weekly kilometer goal.'),
        ]);
        $Fieldset->addHandle($this->handle('BE_DAYS_FOR_WEEK_KM_MIN'), [
            'label' => $this->translator->trans('Days for week kilometer (minimum)'),
            'tooltip' => $this->translator->trans('This value will be used if not enough data is available.'),
        ]);
        $Fieldset->addHandle($this->handle('BE_PERCENTAGE_WEEK_KM'), [
            'label' => $this->translator->trans('Factor for week kilometers'),
            'tooltip' => $this->translator->trans('Percentage as value between 0.00 and 1.00.'),
        ]);

        return $Fieldset;
    }

    protected function registerOnchangeEvents()
    {
        $recalculate = function (): void {
            self::triggerRecalculation($this->translator);
        };

        $this->handle('BE_MIN_KM_FOR_LONGJOG')
            ->registerOnchangeEvent($recalculate);
        $this->handle('BE_DAYS_FOR_LONGJOGS')
            ->registerOnchangeEvent($recalculate);
        $this->handle('BE_DAYS_FOR_WEEK_KM')
            ->registerOnchangeEvent($recalculate);
        $this->handle('BE_DAYS_FOR_WEEK_KM_MIN')
            ->registerOnchangeEvent($recalculate);
        $this->handle('BE_PERCENTAGE_WEEK_KM')
            ->registerOnchangeEvent($recalculate);
    }

    public static function triggerRecalculation(TranslatorInterface $translator): void
    {
        if (! self::$TRIGGERED) {
            self::$TRIGGERED = true;

            $oldValue = CalculationBasicEndurance::getConst($translator);
            CalculationBasicEndurance::recalculateValue($translator);
            $newValue = CalculationBasicEndurance::getConst($translator);

            Messages::addValueRecalculated($translator, $translator->trans('Marathon shape'), $newValue . ' &#37;', $oldValue . ' &#37;');
        }
    }
}
