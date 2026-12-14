<?php

namespace Runalyze\Configuration\Category;

use Helper;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Configuration\Fieldset;
use Runalyze\Configuration\Messages;
use Runalyze\Metrics\Distance\Unit\Meter;
use Runalyze\Parameter\Boolean;
use Runalyze\Parameter\FloatingPoint;
use Runalyze\Parameter\Integer;
use Runalyze\Parameter\Textline;
use Symfony\Contracts\Translation\TranslatorInterface;

class VO2max extends \Runalyze\Configuration\Category
{
    private static bool $TRIGGERED = false;

    protected function key(): string
    {
        return 'vo2max';
    }

    protected function createHandles()
    {
        $this->createHandle('VO2MAX_DAYS', new Integer(30));
        $this->createHandle('VO2MAX_MANUAL_CORRECTOR', new FloatingPoint(null, [
            'min' => 0.50,
            'max' => 2.00,
            'null' => true,
        ]));
        $this->createHandle('VO2MAX_MANUAL_VALUE', new Textline(''));

        $this->createHandle('VO2MAX_USE_CORRECTION_FOR_ELEVATION', new Boolean(false));
        $this->createHandle('VO2MAX_CORRECTION_POSITIVE_ELEVATION', new Integer(2));
        $this->createHandle('VO2MAX_CORRECTION_NEGATIVE_ELEVATION', new Integer(-1));
    }

    public function days(): int
    {
        return $this->get('VO2MAX_DAYS');
    }

    public function manualFactor(): ?float
    {
        return $this->get('VO2MAX_MANUAL_CORRECTOR');
    }

    public function useManualFactor(): bool
    {
        return $this->get('VO2MAX_MANUAL_CORRECTOR') !== null;
    }

    public function manualValue(): float
    {
        return (float) Helper::CommaToPoint($this->get('VO2MAX_MANUAL_VALUE'));
    }

    public function useManualValue(): bool
    {
        return $this->manualValue() > 0.0;
    }

    public function useElevationCorrection(): bool
    {
        return $this->get('VO2MAX_USE_CORRECTION_FOR_ELEVATION');
    }

    public function correctionForPositiveElevation(): int
    {
        return $this->get('VO2MAX_CORRECTION_POSITIVE_ELEVATION');
    }

    public function correctionForNegativeElevation(): int
    {
        return $this->get('VO2MAX_CORRECTION_NEGATIVE_ELEVATION');
    }

    protected function registerOnchangeEvents()
    {
        $recalculate = function (): void {
            self::triggerRecalculation($this->translator);
        };

        $useCleanup = function (): void {
            Messages::useCleanup($this->translator);
        };

        $this->handle('VO2MAX_DAYS')
            ->registerOnchangeEvent($recalculate);
        $this->handle('VO2MAX_DAYS')
            ->registerOnchangeFlag((string) ReloadFlag::ALL);

        $this->handle('VO2MAX_MANUAL_CORRECTOR')
            ->registerOnchangeEvent($recalculate);
        $this->handle('VO2MAX_MANUAL_CORRECTOR')
            ->registerOnchangeFlag((string) ReloadFlag::ALL);

        $this->handle('VO2MAX_MANUAL_VALUE')
            ->registerOnchangeFlag((string) ReloadFlag::PLUGINS);

        $this->handle('VO2MAX_USE_CORRECTION_FOR_ELEVATION')
            ->registerOnchangeEvent($useCleanup);
        $this->handle('VO2MAX_CORRECTION_POSITIVE_ELEVATION')
            ->registerOnchangeEvent($useCleanup);
        $this->handle('VO2MAX_CORRECTION_NEGATIVE_ELEVATION')
            ->registerOnchangeEvent($useCleanup);
    }

    public function Fieldset(bool $legacy = true): \Runalyze\Configuration\Fieldset
    {
        $Fieldset = new Fieldset($this->translator->trans('VO<sub>2</sub>max estimation'), $legacy, $this->translator);

        $Fieldset->addHandle($this->handle('VO2MAX_DAYS'), [
            'label' => $this->translator->trans('Time constant length for VO<sub>2</sub>max'),
            'tooltip' => $this->translator->trans('Time constant length for VO<sub>2</sub>max rolling average'),
        ]);

        $Fieldset->addHandle($this->handle('VO2MAX_MANUAL_CORRECTOR'), [
            'label' => $this->translator->trans('Manual correction factor'),
            'tooltip' => $this->translator->trans('Manual correction factor (e.g. 0.9), if the automatic factor does not fit. Can be left empty.')
                . '<br>' . sprintf($this->translator->trans('Value must be between %s and %s.'), '0.50', '2.00'),
        ]);

        $Fieldset->addHandle($this->handle('VO2MAX_MANUAL_VALUE'), [
            'label' => $this->translator->trans('Use fixed VO<sub>2</sub>max value'),
            'tooltip' => $this->translator->trans('Fixed VO<sub>2</sub>max value (e.g. 55), if the estimation does not fit. Can be left empty.'),
        ]);

        $Fieldset->addHandle($this->handle('VO2MAX_USE_CORRECTION_FOR_ELEVATION'), [
            'label' => $this->translator->trans('Adapt for elevation'),
            'tooltip' => $this->translator->trans('The distance can be corrected by a formula from Peter Greif to adapt for elevation.'),
        ]);

        $Fieldset->addHandle($this->handle('VO2MAX_CORRECTION_POSITIVE_ELEVATION'), [
            'label' => $this->translator->trans('Correction per positive elevation'),
            'tooltip' => $this->translator->trans('Add for each meter upwards X meter to the distance.') . ' (' . $this->translator->trans('Only for VO2max estimation') . ')',
            'unit' => new Meter()->getAppendix(),
        ]);

        $Fieldset->addHandle($this->handle('VO2MAX_CORRECTION_NEGATIVE_ELEVATION'), [
            'label' => $this->translator->trans('Correction per negative elevation'),
            'tooltip' => $this->translator->trans('Add for each meter downwards X meter to the distance.') . ' (' . $this->translator->trans('Only for VO2max estimation') . ')',
            'unit' => new Meter()->getAppendix(),
        ]);

        return $Fieldset;
    }

    public static function triggerRecalculation(TranslatorInterface $translator): void
    {
        if (! self::$TRIGGERED) {
            self::$TRIGGERED = true;

            $Data = \Runalyze\Configuration::Data($translator);

            $oldValue = $Data->vo2maxShape();
            $newValue = $Data->recalculateVO2maxShape();

            Messages::addValueRecalculated($translator, $translator->trans('VO<sub>2</sub>max shape'), number_format($newValue, 1), number_format($oldValue, 1));
        }
    }
}
