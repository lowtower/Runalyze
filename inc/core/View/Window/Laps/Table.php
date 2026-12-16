<?php

/**
 * This file contains class::Table
 * @package Runalyze\View\Window\Laps
 */

namespace Runalyze\View\Window\Laps;

use FormularFieldset;
use Helper;
use Runalyze\Activity\Duration;
use Runalyze\Activity\Elevation;
use Runalyze\Activity\HeartRate;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityDataview;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\PaceFormatter;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Data\Laps\Laps;
use Runalyze\Metrics\Velocity\Unit\AbstractPaceUnit;
use Runalyze\Model\Activity;
use Runalyze\Model\Swimdata;
use Runalyze\Parameter\Application\DistanceUnitSystem;
use Runalyze\Parser\Activity\FileType\FitWorkoutStep;
use Runalyze\Profile\Sport\SportProfile;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity\LegacyActivityViewSettings;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Display table for laps
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Window\Laps
 */
class Table
{
    public const string CSS_ID = 'rounds-info-window';

    protected int $averageSecondsPerKilometer;

    private readonly PaceFormatter $paceFormatter;

    protected ?Duration $AverageTime = null;

    protected int $IndexActive = 1;

    protected int $IndexResting = 1;

    protected array $AdditionalKeys;

    /**
     * contains the decoded splits-additional infos as a object array.
     */
    protected array $splitsAdditional = [];

    private readonly bool $showIntensity;

    private readonly TranslatorInterface $translator;

    private readonly DistanceUnitSystem $distanceUnit;

    private readonly ActivityViewSettings $viewSettings;

    public function __construct(
        protected Laps $Laps,
        protected Duration $DemandedTime,
        private readonly float $demandedSecondsPerKilometer,
        AbstractPaceUnit $paceUnit,
        int $internalSportProfileEnum,
        ?array $splitsAdditional = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        $configuration = $this->Laps->configuration();
        $this->viewSettings = $configuration instanceof RunalyzeConfigurationList
            ? new AccountActivityViewSettings($configuration)
            : new LegacyActivityViewSettings($this->translator);
        $this->distanceUnit = $this->viewSettings->distanceUnitSystem();
        $this->paceFormatter = new PaceFormatter($paceUnit);
        $this->defineAdditionalKeys($internalSportProfileEnum === SportProfile::RUNNING);

        // #TSC: parse the additional infos (only if it has the same lap count)
        if (! empty($splitsAdditional) && count($splitsAdditional['data']) === $this->Laps->num()) {
            $this->splitsAdditional = $splitsAdditional;
        }

        // only show column intensity, if more types than ACTIVE and REST available
        $this->showIntensity = $this->Laps->hasMoreThanActiveOrRestLaps();
    }

    protected function defineAdditionalKeys(bool $isRunning)
    {
        $additionalKeys = [];
        foreach ($this->Laps->objects() as $lap) {
            $additionalKeys = array_merge($additionalKeys, $lap->additionalValues());
        }

        $this->AdditionalKeys = array_keys($additionalKeys);

        if (! $isRunning) {
            $this->AdditionalKeys = array_diff($this->AdditionalKeys, [
                Activity\Entity::GROUNDCONTACT,
                Activity\Entity::GROUNDCONTACT_BALANCE,
                Activity\Entity::VERTICAL_OSCILLATION,
                Activity\Entity::VERTICAL_RATIO,
                Activity\Entity::STRIDE_LENGTH,
                Activity\Entity::VO2MAX,
            ]);
        }
    }

    public function setAverage(int $secondsPerKilometer, ?Duration $time = null): void
    {
        $this->averageSecondsPerKilometer = $secondsPerKilometer;
        $this->AverageTime = $time;
    }

    /**
     * Display rounds
     */
    public function display(): void
    {
        $Fieldset = new FormularFieldset($this->translator->trans('Laps'), $this->translator);
        $Fieldset->setId('rounds');
        $Fieldset->setHtmlCode($this->html());
        $Fieldset->display();
    }

    public function html(): string
    {
        $this->IndexActive = 1;
        $this->IndexResting = 1;

        return $this->tableHeader() . $this->tableBody() . $this->tableFooter();
    }

    protected function tableHeader(): string
    {
        // #TSC make width as possible with 100%
        return '<table class="fullwidth zebra-style zebra-blue" id="' . self::CSS_ID . '" data-runalyze-tablesorter style="width: 100%">'
                . '<thead>'
                    . '<tr>'
                        . '<th data-sorter="order">#</th>'
                        . ($this->showIntensity ? '<th data-sorter="type">' . $this->translator->trans('Type') . '</th>' : '')
                        . '<th data-sorter="distance">' . $this->translator->trans('Distance') . '</th>'
                        . '<th data-sorter="resulttime">' . $this->translator->trans('Time') . '</th>'
                        . '<th data-sorter="distance">' . $this->translator->trans('Lap') . '</th>'
                        . '<th data-sorter="resulttime">' . $this->translator->trans('Duration') . '</th>'
                        . ($this->DemandedTime->isZero() ? '' : '<th>' . $this->translator->trans('Diff.') . '</th>')
                        . '<th>' . ($this->paceFormatter->isTimeFormat() ? $this->translator->trans('Pace') : $this->translator->trans('Speed')) . '</th>'
                        . ($this->demandedSecondsPerKilometer <= 0.0 ? '' : '<th>' . $this->translator->trans('Diff.') . '</th>')
                        . '<th>' . $this->translator->trans('avg.') . ' ' . $this->translator->trans('HR') . '</th>'
                        . '<th>' . $this->translator->trans('max.') . ' ' . $this->translator->trans('HR') . '</th>'
                        . '<th data-sorter="false">' . $this->translator->trans('elevation') . '</th>'
                        . $this->tableHeaderForAdditionalKeys()
                        . $this->tableHeaderForSplitsAdditional()
                    . '</tr>'
                . '</thead>';
    }

    protected function tableHeaderForAdditionalKeys(): string
    {
        $Code = '';

        foreach ($this->AdditionalKeys as $key) {
            $Code .= '<th class="small">' . $this->labelForAdditionalValue($key) . '</th>';
        }

        return $Code;
    }

    /**
     * shows the table header for the split-additional informations.
     * this is dynamical regarding the json content.
     * #TSC
     */
    protected function tableHeaderForSplitsAdditional(): string
    {
        $Code = '';

        // parse the json and select all keys
        if ($this->splitsAdditional !== []) {
            foreach ($this->splitsAdditional['keys'] as $key) {
                $Code .= '<th class="small">' . htmlspecialchars(ucfirst($key), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</th>';
            }
        }

        return $Code;
    }

    protected function tableBody(): string
    {
        $Code = '<tbody class="top-and-bottom-border">';

        for ($i = 0, $num = $this->Laps->num(); $i < $num; ++$i) {
            $Code .= $this->tableRowFor($i);
        }

        return $Code . '</tbody>';
    }

    protected function tableRowFor(int $i): string
    {
        $Lap = $this->Laps->at($i);
        $lapPace = $Lap->paceInSecondsPerKilometer();

        return '<tr class="c ' . ($Lap->isActive() ? '' : 'unimportant') . '">'
                . '<td class="small">' . ($Lap->isActive() ? ($this->IndexActive++) . '.' : '(' . ($this->IndexResting++) . '.)') . '</td>'
                . ($this->showIntensity ? '<td>' . $Lap->getMode()->getTranslatedLabel($this->translator) . '</td>' : '')
                . '<td>' . ($Lap->hasTrackValues() ? $Lap->trackDistance()->string() : '-') . '</td>'
                . '<td>' . ($Lap->hasTrackValues() ? $Lap->trackDuration()->string() : '-') . '</td>'
                . '<td>' . $Lap->distance()->string() . '</td>'
                . '<td>' . $Lap->duration()->string() . '</td>'
                . ($this->DemandedTime->isZero() ? '' : '<td>' . $Lap->duration()->compareTo($this->DemandedTime, true) . '</td>')
                . '<td>' . ($lapPace !== null ? $this->paceFormatter->format($lapPace) : '-') . '</td>'
                . ($this->demandedSecondsPerKilometer <= 0.0 ? '' : '<td>' . ($lapPace !== null ? $this->paceFormatter->compare($lapPace, (int) round($this->demandedSecondsPerKilometer)) : '-') . '</td>')
                . '<td>' . ($Lap->hasHR() ? Helper::Unknown($Lap->HRavg()->string(), '-') : '-') . '</td>'
                . '<td>' . ($Lap->hasHR() ? Helper::Unknown($Lap->HRmax()->string(), '-') : '-') . '</td>'
                . '<td>' . ($Lap->hasElevation() ? '+' . new Elevation($Lap->elevationUp(), $this->distanceUnit, $this->translator)->string(false) . '/-' . new Elevation($Lap->elevationDown(), $this->distanceUnit, $this->translator)->string(false) : '-') . '</td>'
                . $this->additionalTableCellsFor($Lap)
                . $this->splitsAdditionalCells($i)
            . '</tr>';
    }

    protected function additionalTableCellsFor(\Runalyze\Data\Laps\Lap $Lap): string
    {
        $Code = '';

        // #TSC show no values for rest-laps
        if (! $Lap->isActive()) {
            if (count($this->AdditionalKeys) > 0) {
                return $Code . '<td colspan="' . count($this->AdditionalKeys) . '"></td>';
            }

            return $Code;
        }

        $View = new ActivityDataview(new Activity\Entity(
            $Lap->additionalValues(),
            $this->translator
        ), $this->translator, $this->viewSettings);

        foreach ($this->AdditionalKeys as $key) {
            match ($key) {
                Activity\Entity::CADENCE => $Code .= '<td>' . $View->cadence()->asString() . '</td>',
                Activity\Entity::GROUNDCONTACT => $Code .= '<td>' . $View->groundcontact() . '</td>',
                Activity\Entity::GROUNDCONTACT_BALANCE => $Code .= '<td>' . $View->groundcontactBalance() . '</td>',
                Activity\Entity::VERTICAL_OSCILLATION => $Code .= '<td>' . $View->verticalOscillation() . '</td>',
                Activity\Entity::VERTICAL_RATIO => $Code .= '<td>' . $View->verticalRatio() . '</td>',
                Activity\Entity::STRIDE_LENGTH => $Code .= '<td>' . $View->strideLength()->string() . '</td>',
                Activity\Entity::VO2MAX => $Code .= '<td>' . $View->vo2max()->value() . '</td>',
                Activity\Entity::POWER => $Code .= '<td>' . $View->power() . '</td>',
                // #TSC new info from swimming; i'm not using the $View for this
                Swimdata\Entity::STROKE => $Code .= '<td>' . round($Lap->additionalValues()[$key], 1) . '</td>',
                Activity\Entity::TOTAL_STROKES, Swimdata\Entity::SWOLF, Swimdata\Entity::SWOLFCYCLES, 'lanes' => $Code .= '<td>' . round($Lap->additionalValues()[$key]) . '</td>',
                default => $Code .= '<td></td>',
            };
        }

        return $Code;
    }

    protected function labelForAdditionalValue(string $key): string
    {
        return match ($key) {
            Activity\Entity::CADENCE => $this->translator->trans('Cadence'),
            Activity\Entity::GROUNDCONTACT => $this->translator->trans('Ground contact time'),
            Activity\Entity::GROUNDCONTACT_BALANCE => $this->translator->trans('Ground contact balance'),
            Activity\Entity::VERTICAL_OSCILLATION => $this->translator->trans('Vertical oscillation'),
            Activity\Entity::VERTICAL_RATIO => $this->translator->trans('Vertical ratio'),
            Activity\Entity::STRIDE_LENGTH => $this->translator->trans('Stride length'),
            Activity\Entity::VO2MAX => 'VO<sub>2</sub>max',
            Activity\Entity::POWER => $this->translator->trans('Power'),
            'lanes' => '# ' . $this->translator->trans('Lanes'),
            Swimdata\Entity::STROKE => '&#8709; ' . $this->translator->trans('Strokes') . '/' . $this->translator->trans('Track'),
            Activity\Entity::TOTAL_STROKES => $this->translator->trans('Total strokes'),
            Swimdata\Entity::SWOLF => '&#8709; ' . $this->translator->trans('Swolf'),
            Swimdata\Entity::SWOLFCYCLES => '&#8709; ' . $this->translator->trans('SWOLFcycles'),
            default => '',
        };
    }

    /**
     * hows the cell values from the json.
     * this is dynamical regarding the json content.
     * #TSC
     */
    protected function splitsAdditionalCells(int $idx): string
    {
        $Code = '';

        if ($this->splitsAdditional === []) {
            return $Code;
        }

        $obj = $this->splitsAdditional['data'][$idx];

        // Use the first lap as a template for HR formatting.
        $FirstLap = $this->Laps->at(0);

        $hr = $FirstLap->hasHR() ? clone $FirstLap->HRavg() : new HeartRate(
            null,
            translator: $this->translator,
            preferredUnit: $this->Laps->configuration()?->getGeneral()->getHeartRateUnit()
        );

        foreach ($this->splitsAdditional['keys'] as $key) {
            if (array_key_exists((string) $key, $obj)) {
                if (str_contains($key, FitWorkoutStep::ADD_TARGET_SPEED)) {
                    // if additional is a pace-unit
                    $pace = PaceFormatter::secondsPerKilometer(1.0, $obj[$key] / 1000); // target speed is in m/s
                    $Code .= '<td>' . $this->paceFormatter->format($pace) . '</td>';
                } elseif (str_contains($key, FitWorkoutStep::ADD_TARGET_HR)) {
                    // if additional is a HR
                    $hr->setBPM($obj[$key]);
                    $Code .= '<td>' . $hr->string() . '</td>';
                } else {
                    $Code .= '<td>' . htmlspecialchars((string) $obj[$key], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</td>';
                }
            } else {
                $Code .= '<td></td>';
            }
        }

        return $Code;
    }

    protected function tableFooter(): string
    {
        $Code = '<tbody>';
        $Code .= '<tr class="no-zebra"><td colspan="' . ($this->showIntensity ? '5' : '4') . '" class="r">' . $this->translator->trans('Average') . ':</td>';
        $Code .= '<td class="c">' . ($this->AverageTime instanceof Duration ? $this->AverageTime->string() : '') . '</td>';
        $Code .= ($this->DemandedTime->isZero() ? '' : '<td></td>');
        $Code .= '<td class="c">' . $this->paceFormatter->format($this->averageSecondsPerKilometer) . '</td>';
        $Code .= ($this->demandedSecondsPerKilometer <= 0.0 ? '' : '<td></td>');
        $Code .= '<td colspan="' . (3 + count($this->AdditionalKeys)) . '"></td>';
        $Code .= '</tr>';
        $Code .= '</tbody>';
        $Code .= '</table>';

        return $Code . $this->checkboxToToggleInactiveSplits();
    }

    protected function checkboxToToggleInactiveSplits(): string
    {
        if ($this->IndexActive === 1 || $this->IndexResting === 1) {
            return '';
        }

        $Code = '<p class="checkbox-first">';
        $Code .= '<label>';
        $Code .= '<input type="checkbox" name="toggle-active-splits" id="toggle-active-splits" data-runalyze-visibility-target="#' . self::CSS_ID . ' tr.unimportant" checked> ';
        $Code .= $this->translator->trans('Show inactive splits');
        $Code .= '</label>';
        $Code .= '</p>';

        return $Code;
    }
}
