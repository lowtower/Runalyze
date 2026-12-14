<?php

/**
 * This file contains class::Trimp
 * @package Runalyze\Configuration\Category
 */

namespace Runalyze\Configuration\Category;

use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Configuration\Fieldset;
use Runalyze\Configuration\Messages;
use Runalyze\Parameter\Boolean;
use Runalyze\Parameter\Integer;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Configuration category: Trimp
 * @author Hannes Christiansen
 * @package Runalyze\Configuration\Category
 */
class Trimp extends \Runalyze\Configuration\Category
{
    private static bool $TRIGGERED = false;

    protected function key(): string
    {
        return 'trimp';
    }

    protected function createHandles(): void
    {
        $this->createHandle('ATL_DAYS', new Integer(7));
        $this->createHandle('CTL_DAYS', new Integer(42));
        $this->createHandle('TRIMP_MODEL_IN_PERCENT', new Boolean(true));
        $this->createHandle('TSB_IN_PERCENT', new Boolean(false));
    }

    public function daysForATL(): int
    {
        return $this->get('ATL_DAYS');
    }

    public function daysForCTL(): int
    {
        return $this->get('CTL_DAYS');
    }

    public function showInPercent(): bool
    {
        return $this->get('TRIMP_MODEL_IN_PERCENT');
    }

    public function showTSBinPercent(): bool
    {
        return $this->get('TSB_IN_PERCENT');
    }

    protected function registerOnchangeEvents(): void
    {
        $recalculate = function (): void {
            self::triggerRecalculation($this->translator);
        };

        $this->handle('ATL_DAYS')
            ->registerOnchangeEvent($recalculate);
        $this->handle('ATL_DAYS')
            ->registerOnchangeFlag((string) ReloadFlag::PLUGINS);

        $this->handle('CTL_DAYS')
            ->registerOnchangeEvent($recalculate);
        $this->handle('CTL_DAYS')
            ->registerOnchangeFlag((string) ReloadFlag::PLUGINS);

        $this->handle('TRIMP_MODEL_IN_PERCENT')
            ->registerOnchangeFlag((string) ReloadFlag::PLUGINS);
        $this->handle('TSB_IN_PERCENT')
            ->registerOnchangeFlag((string) ReloadFlag::PLUGINS);
    }

    public function Fieldset(bool $legacy = true): Fieldset
    {
        $Fieldset = new Fieldset($this->translator->trans('TRIMP'), $legacy, $this->translator);

        $Fieldset->addHandle($this->handle('ATL_DAYS'), [
            'label' => $this->translator->trans('Days for ATL'),
            'tooltip' => $this->translator->trans('Number of days for ATL time constant'),
        ]);

        $Fieldset->addHandle($this->handle('CTL_DAYS'), [
            'label' => $this->translator->trans('Days for CTL'),
            'tooltip' => $this->translator->trans('Number of days for CTL time constant'),
        ]);

        $Fieldset->addHandle($this->handle('TRIMP_MODEL_IN_PERCENT'), [
            'label' => $this->translator->trans('Show ATL/CTL in percent of your maximum'),
            'tooltip' => $this->translator->trans('By default ATL/CTL are scaled based on your historical maximum. '
                            . 'This can lead to wrong assumptions if you were overtrained. '
                            . 'Deactivate this option in that case.'),
        ]);

        $Fieldset->addHandle($this->handle('TSB_IN_PERCENT'), [
            'label' => $this->translator->trans('Show TSB in percent of ATL/CTL'),
            'tooltip' => $this->translator->trans('The scale of TSB values depends on your ATL/CTL. '
                            . 'You can display TSB as percentage of your current ATL/CTL to keep consistency.'),
        ]);

        return $Fieldset;
    }

    public static function triggerRecalculation(TranslatorInterface $translator): void
    {
        if (! self::$TRIGGERED) {
            self::$TRIGGERED = true;

            $Data = \Runalyze\Configuration::Data($translator);

            $oldCTL = $Data->maxCTL();
            $oldATL = $Data->maxATL();

            $Data->recalculateMaxValues();

            $newCTL = $Data->maxCTL();
            $newATL = $Data->maxATL();

            Messages::addValueRecalculated($translator, $translator->trans('Maximal CTL'), (string) $newCTL, (string) $oldCTL);
            Messages::addValueRecalculated($translator, $translator->trans('Maximal ATL'), (string) $newATL, (string) $oldATL);
        }
    }
}
