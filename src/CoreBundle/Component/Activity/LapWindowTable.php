<?php

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\SwimSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Laps\Lap;
use Runalyze\Bundle\CoreBundle\Component\Activity\Laps\Laps;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Duration;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Elevation;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\HeartRate;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Runalyze\Bundle\CoreBundle\Services\Import\Parser\FitWorkoutStep;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Display table for laps
 *
 * @author Hannes Christiansen
 */
class LapWindowTable
{
    public const string CSS_ID = 'rounds-info-window';

    protected int $averageSecondsPerKilometer;

    private readonly PaceFormatter $paceFormatter;

    protected ?Duration $AverageTime = null;

    protected int $IndexActive = 1;

    protected int $IndexResting = 1;

    /**
     * @var array<int, int|string>
     */
    protected array $AdditionalKeys;

    /**
     * Decoded additional split measurements.
     * @var array<string, mixed>
     */
    protected array $splitsAdditional = [];

    private readonly bool $showIntensity;

    private readonly DistanceUnitSystem $distanceUnit;

    private readonly ActivityViewSettings $viewSettings;

    /**
     * @param array<string, mixed>|null $splitsAdditional
     */
    public function __construct(
        protected Laps $Laps,
        protected Duration $DemandedTime,
        private readonly float $demandedSecondsPerKilometer,
        PaceUnit $paceUnit,
        InternalSport $internalSport,
        private readonly TranslatorInterface $translator,
        ?array $splitsAdditional = null
    ) {
        $this->viewSettings = $this->Laps->viewSettings();
        $this->distanceUnit = $this->viewSettings->distanceUnitSystem();
        $this->paceFormatter = new PaceFormatter($paceUnit);
        $this->defineAdditionalKeys($internalSport === InternalSport::Running);

        // #TSC: parse the additional infos (only if it has the same lap count)
        if (! empty($splitsAdditional) && count($splitsAdditional['data']) === $this->Laps->num()) {
            $this->splitsAdditional = $splitsAdditional;
        }

        // only show column intensity, if more types than ACTIVE and REST available
        $this->showIntensity = $this->Laps->hasMoreThanActiveOrRestLaps();
    }

    protected function defineAdditionalKeys(bool $isRunning): void
    {
        $additionalKeys = [];
        foreach ($this->Laps->objects() as $lap) {
            $additionalKeys = array_merge($additionalKeys, $lap->additionalValues());
        }

        $this->AdditionalKeys = array_keys($additionalKeys);

        if (! $isRunning) {
            $this->AdditionalKeys = array_diff($this->AdditionalKeys, [
                ActivityDetails::GROUNDCONTACT,
                ActivityDetails::GROUNDCONTACT_BALANCE,
                ActivityDetails::VERTICAL_OSCILLATION,
                ActivityDetails::VERTICAL_RATIO,
                ActivityDetails::STRIDE_LENGTH,
                ActivityDetails::VO2MAX,
            ]);
        }
    }

    public function setAverage(int $secondsPerKilometer, ?Duration $time = null): void
    {
        $this->averageSecondsPerKilometer = $secondsPerKilometer;
        $this->AverageTime = $time;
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
            $Code .= '<th class="small">' . $this->labelForAdditionalValue((string) $key) . '</th>';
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
                . ($this->showIntensity ? '<td>' . $Lap->getMode()->trans($this->translator) . '</td>' : '')
                . '<td>' . ($Lap->hasTrackValues() ? $Lap->trackDistance()->string() : '-') . '</td>'
                . '<td>' . ($Lap->hasTrackValues() ? $Lap->trackDuration()->string() : '-') . '</td>'
                . '<td>' . $Lap->distance()->string() . '</td>'
                . '<td>' . $Lap->duration()->string() . '</td>'
                . ($this->DemandedTime->isZero() ? '' : '<td>' . $Lap->duration()->compareTo($this->DemandedTime, true) . '</td>')
                . '<td>' . ($lapPace !== null ? $this->paceFormatter->format($lapPace) : '-') . '</td>'
                . ($this->demandedSecondsPerKilometer <= 0.0 ? '' : '<td>' . ($lapPace !== null ? $this->paceFormatter->compare($lapPace, (int) round($this->demandedSecondsPerKilometer)) : '-') . '</td>')
                . '<td>' . ($Lap->hasHR() ? $Lap->HRavg()->string() : '-') . '</td>'
                . '<td>' . ($Lap->hasHR() ? $Lap->HRmax()->string() : '-') . '</td>'
                . '<td>' . ($Lap->hasElevation() ? '+' . Elevation::format($Lap->elevationUp(), false, $this->distanceUnit) . '/-' . Elevation::format($Lap->elevationDown(), false, $this->distanceUnit) : '-') . '</td>'
                . $this->additionalTableCellsFor($Lap)
                . $this->splitsAdditionalCells($i)
            . '</tr>';
    }

    protected function additionalTableCellsFor(Lap $Lap): string
    {
        $Code = '';

        // #TSC show no values for rest-laps
        if (! $Lap->isActive()) {
            if (count($this->AdditionalKeys) > 0) {
                return $Code . '<td colspan="' . count($this->AdditionalKeys) . '"></td>';
            }

            return $Code;
        }

        $View = new ActivityDataview(new ActivityDetails(
            $Lap->additionalValues(),
            $this->translator
        ), $this->translator, $this->viewSettings);

        foreach ($this->AdditionalKeys as $key) {
            match ($key) {
                ActivityDetails::CADENCE => $Code .= '<td>' . $View->cadence()->asString() . '</td>',
                ActivityDetails::GROUNDCONTACT => $Code .= '<td>' . $View->groundcontact() . '</td>',
                ActivityDetails::GROUNDCONTACT_BALANCE => $Code .= '<td>' . $View->groundcontactBalance() . '</td>',
                ActivityDetails::VERTICAL_OSCILLATION => $Code .= '<td>' . $View->verticalOscillation() . '</td>',
                ActivityDetails::VERTICAL_RATIO => $Code .= '<td>' . $View->verticalRatio() . '</td>',
                ActivityDetails::STRIDE_LENGTH => $Code .= '<td>' . $View->strideLength()->string() . '</td>',
                ActivityDetails::VO2MAX => $Code .= '<td>' . $View->vo2max() . '</td>',
                ActivityDetails::POWER => $Code .= '<td>' . $View->power() . '</td>',
                // #TSC new info from swimming; i'm not using the $View for this
                SwimSeries::STROKE => $Code .= '<td>' . round($Lap->additionalValues()[$key], 1) . '</td>',
                ActivityDetails::TOTAL_STROKES, SwimSeries::SWOLF, SwimSeries::SWOLFCYCLES, 'lanes' => $Code .= '<td>' . round($Lap->additionalValues()[$key]) . '</td>',
                default => $Code .= '<td></td>',
            };
        }

        return $Code;
    }

    protected function labelForAdditionalValue(string $key): string
    {
        return match ($key) {
            ActivityDetails::CADENCE => $this->translator->trans('Cadence'),
            ActivityDetails::GROUNDCONTACT => $this->translator->trans('Ground contact time'),
            ActivityDetails::GROUNDCONTACT_BALANCE => $this->translator->trans('Ground contact balance'),
            ActivityDetails::VERTICAL_OSCILLATION => $this->translator->trans('Vertical oscillation'),
            ActivityDetails::VERTICAL_RATIO => $this->translator->trans('Vertical ratio'),
            ActivityDetails::STRIDE_LENGTH => $this->translator->trans('Stride length'),
            ActivityDetails::VO2MAX => 'VO<sub>2</sub>max',
            ActivityDetails::POWER => $this->translator->trans('Power'),
            'lanes' => '# ' . $this->translator->trans('Lanes'),
            SwimSeries::STROKE => '&#8709; ' . $this->translator->trans('Strokes') . '/' . $this->translator->trans('Track'),
            ActivityDetails::TOTAL_STROKES => $this->translator->trans('Total strokes'),
            SwimSeries::SWOLF => '&#8709; ' . $this->translator->trans('Swolf'),
            SwimSeries::SWOLFCYCLES => '&#8709; ' . $this->translator->trans('SWOLFcycles'),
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
            preferredUnit: $this->viewSettings->heartRateUnit()
        );

        foreach ($this->splitsAdditional['keys'] as $key) {
            if (array_key_exists((string) $key, $obj)) {
                if (str_contains($key, FitWorkoutStep::ADD_TARGET_SPEED) && is_numeric($obj[$key])) {
                    // if additional is a pace-unit
                    $pace = PaceFormatter::secondsPerKilometer(1.0, $obj[$key] / 1000); // target speed is in m/s
                    $Code .= '<td>' . $this->paceFormatter->format($pace) . '</td>';
                } elseif (str_contains($key, FitWorkoutStep::ADD_TARGET_HR) && is_numeric($obj[$key])) {
                    // if additional is a HR
                    $hr->setBPM((float) $obj[$key]);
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
