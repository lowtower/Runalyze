<?php

/**
 * This file contains class::Form
 * @package Runalyze\View\Window\Laps
 */

namespace Runalyze\View\Window\Laps;

use Ajax;
use Formular;
use FormularCheckbox;
use FormularFieldset;
use FormularInput;
use Runalyze\Bundle\CoreBundle\Component\Activity\LapWindowOptions;
use Runalyze\Configuration;
use Runalyze\Metrics\Velocity\Unit\SecondsPerKilometer;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Display form for laps window
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Window\Laps
 */
class Form
{
    /**
     * @var \FormularFieldset
     */
    protected $Fieldset;

    private readonly TranslatorInterface $translator;

    /**
     * Construct form
     */
    public function __construct(
        private readonly LapWindowOptions $options,
        private readonly bool $hasHandmadeSplits,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();

        $this->createFieldset();
    }

    /**
     * Create fieldset for configuration
     */
    protected function createFieldset()
    {
        $this->Fieldset = new FormularFieldset($this->translator->trans('Calculate laps'));
        $this->Fieldset->addField($this->lapDistanceField());
        $this->Fieldset->addField($this->lapTimeField());
        $this->Fieldset->addField($this->distancesField());
        $this->Fieldset->addField($this->timeField());
        $this->Fieldset->addField($this->paceField());
        $this->Fieldset->addField($this->timesField());
        $this->Fieldset->setLayoutForFields(FormularFieldset::$LAYOUT_FIELD_W33);
    }

    /**
     * Field: lap distance
     */
    protected function lapDistanceField(): \FormularInput
    {
        $distance = $this->options->distance ?? ($this->hasHandmadeSplits ? '' : '1');
        $Field = new FormularInput(
            'distance',
            Ajax::tooltip($this->translator->trans('Lap every ...'), $this->translator->trans('Distance, after which a new lap should start')),
            $distance,
            readPost: false
        );
        $Field->setUnit(Configuration::General($this->translator)->distanceUnitSystem()->distanceUnit());

        return $Field;
    }

    /**
     * Field: lap time
     */
    protected function lapTimeField(): \FormularInput
    {
        $Field = new FormularInput(
            'time',
            Ajax::tooltip('<small>' . $this->translator->trans('or') . ':</small> ' . $this->translator->trans('Lap every ...'), $this->translator->trans('Time, after which a new lap should start')),
            $this->options->time,
            readPost: false
        );
        $Field->setPlaceholder('h:mm:ss');
        $Field->addCSSclass('c');

        return $Field;
    }

    /**
     * Field: manual distances
     */
    protected function distancesField(): \FormularInput
    {
        $Field = new FormularInput('manual-distances', Ajax::tooltip(
            '<small>' . $this->translator->trans('or') . ':</small> ' . $this->translator->trans('Manual distances'),
            $this->translator->trans('List with all distances, comma seperated. Put "+" at the beginning to treat distances as intervals.')
        ), $this->options->manualDistances, readPost: false);
        $Field->setSize(FormularInput::$SIZE_FULL_INLINE);
        $Field->setPlaceholder($this->translator->trans('e.g.') . ' 5, 10, 21.1 ' . $this->translator->trans('or') . ' +0.4, 0.8, 0.4');
        $Field->setUnit(Configuration::General($this->translator)->distanceUnitSystem()->distanceUnit());

        return $Field;
    }

    /**
     * Field: manual times
     */
    protected function timesField(): \FormularInput
    {
        $Field = new FormularInput('manual-times', Ajax::tooltip(
            '<small>' . $this->translator->trans('or') . ':</small> ' . $this->translator->trans('Manual times'),
            $this->translator->trans('List with all times, comma seperated. Put "+" at the beginning to treat times as intervals.')
        ), $this->options->manualTimes, readPost: false);
        $Field->setSize(FormularInput::$SIZE_FULL_INLINE);
        $Field->setPlaceholder($this->translator->trans('e.g.') . ' 30:00, 1:00:00 ' . $this->translator->trans('or') . " +15', 30', 15'");

        return $Field;
    }

    /**
     * Field: time goal
     */
    protected function timeField(): \FormularInput
    {
        $Field = new FormularInput('demanded-time', $this->translator->trans('Lap time goal'), $this->options->demandedTime, readPost: false);
        $Field->setPlaceholder('h:mm:ss');
        $Field->addCSSclass('c');

        return $Field;
    }

    /**
     * Field: pace goal
     */
    protected function paceField(): \FormularInput
    {
        $Field = new FormularInput('demanded-pace', '<small>' . $this->translator->trans('or') . ':</small> ' . $this->translator->trans('Pace goal'), $this->options->demandedPace, readPost: false);
        $Field->setUnit(new SecondsPerKilometer()->getAppendix());

        return $Field;
    }

    /**
     * Activate difference
     * Add checkbox and warning for differences between handmade laps and total distance.
     */
    public function activateHandmadeDifference(): void
    {
        $Checkbox = new FormularCheckbox(
            'calculate-for-splits',
            $this->translator->trans('Calculate values for handmade splits although total distance does not match.'),
            $this->options->calculateForSplits ? 'on' : '',
            readPost: false
        );
        $Checkbox->setLayout(FormularFieldset::$LAYOUT_FIELD_W100_CHECKBOX);

        $this->Fieldset->addField($Checkbox);
        $this->Fieldset->addWarning($this->translator->trans('The total distance of your handmade laps differs from the gps distance.'));
    }

    /**
     * Add info for handmade laps
     */
    public function activateHandmadeInfo(): void
    {
        $this->Fieldset->addInfo($this->translator->trans('Leave lap distances empty to use your handmade laps.'));
    }

    public function display(string $action, ?int $activityId): void
    {
        $Formular = new Formular($action);
        $Formular->setId('rounds-configurator');
        $Formular->addCSSclass('ajax');
        $Formular->addCSSclass('no-automatic-reload');
        $Formular->addFieldset($this->Fieldset);
        if ($activityId !== null) {
            $Formular->addHiddenValue('id', (string) $activityId);
        }
        $Formular->addSubmitButton($this->translator->trans('Show calculated laps'), 'submit-calculated-laps');
        $Formular->addSubmitButton($this->translator->trans('Show manual laps'), 'submit-manual-laps');
        $Formular->display();

        echo '<p>&nbsp;</p>';
        echo $this->getJScode();
    }

    protected function getJScode(): string
    {
        return Ajax::wrapJS(
            'var buttonCalc = $("#rounds-configurator input[name=submit-calculated-laps]");'
            . 'var buttonManual = $("#rounds-configurator input[name=submit-manual-laps]");'
            . 'function updateButtonVisibility() {'
                . 'if ($("#rounds-configurator input:text").filter(function() { return this.value != ""; }).length == 0) {'
                    . 'buttonCalc.addClass("hide");'
                    . 'buttonManual.removeClass("hide");'
                . '} else {'
                    . 'buttonCalc.removeClass("hide");'
                    . 'buttonManual.addClass("hide");'
                . '}'
            . '}'
            . '$("#rounds-configurator input[type=text]").change(updateButtonVisibility);'
            . 'updateButtonVisibility();'
        );
    }
}
