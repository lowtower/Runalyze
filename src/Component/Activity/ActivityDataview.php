<?php

declare(strict_types=1);

namespace App\Component\Activity;

use App\Component\Activity\Data\ActivityDetails;
use App\Component\Activity\Value\AnaerobicTrainingEffect;
use App\Component\Activity\Value\Distance;
use App\Component\Activity\Value\Duration;
use App\Component\Activity\Value\Elevation;
use App\Component\Activity\Value\Energy;
use App\Component\Activity\Value\GroundcontactBalance;
use App\Component\Activity\Value\HeartRate;
use App\Component\Activity\Value\PerformanceCondition;
use App\Component\Activity\Value\SelfEvaluationFeeling;
use App\Component\Activity\Value\StrideLength;
use App\Component\Activity\Value\Temperature;
use App\Component\Activity\Value\TrainingBenefit;
use App\Component\Activity\Value\TrainingEffect;
use App\Component\Activity\Value\VerticalRatio;
use App\Component\Activity\Weather\HeatIndex;
use App\Component\Activity\Weather\WindChillFactor;
use App\Component\Date\CalendarNames;
use App\Component\Date\LocalTime;
use App\Component\Html\StressColor;
use App\Component\Html\TooltipRenderer;
use App\Component\Unit\PaceUnit;
use InvalidArgumentException;
use Symfony\Contracts\Translation\TranslatorInterface;

class ActivityDataview
{
    protected ?Duration $Duration = null;

    protected ?Energy $Energy = null;

    protected ?HeartRate $HRmax = null;

    protected ?HeartRate $HRavg = null;

    protected ?HeartRate $HRavgActive = null;

    protected ?Cadence\AbstractCadence $Cadence = null;

    protected ?StrideLength $StrideLength = null;

    protected ?Elevation $Elevation = null;

    protected ?WindChillFactor $WindChillFactor = null;

    protected ?HeatIndex $HeatIndex = null;

    public function __construct(
        protected ActivityDetails $Activity,
        private readonly TranslatorInterface $translator,
        private readonly ActivityViewSettings $settings
    ) {}

    public function date(string $format = 'd.m.Y'): string
    {
        return new LocalTime($this->Activity->timestamp())->format($format);
    }

    public function daytime(): string
    {
        $time = new LocalTime($this->Activity->timestamp())->format('H:i');

        if ($time !== '00:00') {
            return $time;
        }

        return '';
    }

    public function dateAndDaytime(): string
    {
        return $this->date() . ' ' . $this->daytime();
    }

    public function weekday(): string
    {
        return CalendarNames::weekday($this->translator, (int) new LocalTime($this->Activity->timestamp())->format('w'));
    }

    public function duration(): Duration
    {
        return $this->Duration ??= new Duration($this->Activity->duration());
    }

    public function elapsedTime(): string
    {
        $elapsedTime = $this->Activity->elapsedTime();

        if ($elapsedTime === null || $elapsedTime < $this->Activity->duration()) {
            return '-:--:--';
        }

        return Duration::format($elapsedTime);
    }

    public function distance(?int $decimals = null): string
    {
        return $this->formatDistance($this->Activity->distance(), $decimals, $this->Activity->isTrack());
    }

    public function formatDistance(?float $kilometers, ?int $decimals = null, bool $isTrack = false): string
    {
        $decimals ??= $this->settings->distanceDecimals();

        if ($kilometers > 0) {
            $distance = new Distance($this->translator, $kilometers, $this->settings->distanceUnitSystem());

            return $isTrack ? $distance->stringMeter() : $distance->string(true, $decimals);
        }

        return '';
    }

    public function distanceWithoutEmptyDecimals(): string
    {
        $distance = $this->Activity->distance() ?? 0.0;
        $decimals = ($distance === floor($distance)) ? 0 : null;

        return $this->distance($decimals);
    }

    public function distanceOrDuration(): string
    {
        if ($this->Activity->distance() > 0) {
            return $this->distance();
        }

        return $this->duration()
            ->string();
    }

    public function paceInSecondsPerKilometer(): int
    {
        return PaceFormatter::secondsPerKilometer($this->Activity->duration(), $this->Activity->distance() ?? 0.0);
    }

    public function cadence(): Cadence\AbstractCadence
    {
        return $this->Cadence ??= $this->Activity->sportid() === $this->settings->runningSport()
            ? new Cadence\Running($this->translator, $this->Activity->cadence() ?? 0)
            : new Cadence\General($this->translator, $this->Activity->cadence() ?? 0);
    }

    public function strideLength(): StrideLength
    {
        return $this->StrideLength ??= new StrideLength($this->translator, $this->Activity->strideLength() ?? 0, $this->settings->distanceUnitSystem());
    }

    public function trimp(): string
    {
        $trimp = $this->Activity->trimp() ?? 0;

        return '<span style="color:' . StressColor::forValue($trimp) . ';">' . $trimp . '</span>';
    }

    public function rpe(bool $valueOnly = false): int|string|null
    {
        if ($valueOnly) {
            return $this->Activity->rpe();
        }

        return RpeBadge::render($this->Activity->rpe());
    }

    public function fitVO2maxEstimate(): string
    {
        if ($this->Activity->fitVO2maxEstimate() > 0) {
            return number_format($this->Activity->fitVO2maxEstimate(), 2);
        }

        return '';
    }

    public function fitRecoveryTime(): string
    {
        if ($this->Activity->fitRecoveryTime() > 0) {
            $hours = $this->Activity->fitRecoveryTime() / 60;

            if ($hours > 72) {
                return round($hours / 24) . 'd';
            }

            return round($hours) . 'h';
        }

        return '';
    }

    public function fitHRVscore(): string
    {
        if ($this->Activity->fitHRVscore() > 0) {
            $share = round(min(100, $this->Activity->fitHRVscore() / 10));
            $marker = '<i class="fa fa-fw fa-dot-circle" aria-hidden="true" style="color:color-mix(in oklab, var(--color-warning) ' . $share . '%, var(--color-success));"></i>';

            return TooltipRenderer::wrap($marker . "\u{A0}" . $this->Activity->fitHRVscore(), $this->translator->trans('HRV score'));
        }

        return '';
    }

    public function fitTrainingEffectBenefit(): string
    {
        $benefit = TrainingBenefit::tryFrom($this->Activity->fitTrainingEffectBenefit() ?? 0);

        return $benefit === null ? '' : '<span style="color:' . $benefit->color() . ';">' . $benefit->trans($this->translator) . '</span>';
    }

    public function selfEvaluationFeeling(): string
    {
        $feeling = SelfEvaluationFeeling::tryFrom($this->Activity->fitSelfEvaluationFeeling() ?? 0);

        return $feeling === null ? '' : $feeling->value . ' ' . $feeling->trans($this->translator) . ' ' . $feeling->emoji();
    }

    public function fitTrainingEffect(): string
    {
        return TrainingEffect::format($this->Activity->fitTrainingEffect());
    }

    /**
     * #TSC: This method returns the anaerobic value to display in the dataview (main)-table from the loaded activity.
     */
    public function fitAnaerobicTrainingEffect(): string
    {
        return AnaerobicTrainingEffect::format($this->Activity->fitAnaerobicTrainingEffect());
    }

    public function fitPerformanceCondition(): string
    {
        $start = $this->Activity->fitPerformanceCondition() !== null ? $this->fitPerformanceConditionStart() : '0';
        $end = $this->Activity->fitPerformanceConditionEnd() !== null ? $this->fitPerformanceConditionEnd() : '0';

        if ($start !== '0' || $end !== '0') {
            return $this->formatTwoPartValue($start, $end);
        }

        return '';
    }

    public function fitPerformanceConditionStart(): string
    {
        return PerformanceCondition::format($this->Activity->fitPerformanceCondition());
    }

    public function fitPerformanceConditionEnd(): string
    {
        return PerformanceCondition::format($this->Activity->fitPerformanceConditionEnd());
    }

    /**
     * @return string power with unit
     */
    public function power(): string
    {
        if ($this->Activity->power() > 0) {
            return round($this->Activity->power()) . "\u{A0}W";
        }

        return '';
    }

    /**
     * @return string ground contact time with unit
     */
    public function groundcontact(): string
    {
        if ($this->Activity->groundcontact() > 0) {
            return round($this->Activity->groundcontact()) . "\u{A0}ms";
        }

        return '';
    }

    /**
     * @return string ground contact balance with unit
     */
    public function groundcontactBalance(): string
    {
        if ($this->Activity->groundContactBalance() > 0) {
            return GroundcontactBalance::format($this->Activity->groundContactBalance());
        }

        return '';
    }

    /**
     * @return string vertical oscillation with unit
     */
    public function verticalOscillation(): string
    {
        if ($this->Activity->verticalOscillation() > 0) {
            return number_format($this->Activity->verticalOscillation() / 10, 1) . "\u{A0}cm";
        }

        return '';
    }

    public function verticalRatio(): string
    {
        if ($this->Activity->verticalRatio() > 0) {
            return VerticalRatio::format($this->Activity->verticalRatio());
        }

        return '';
    }

    public function flightTime(): string
    {
        $flightTime = $this->Activity->flightTime();

        if ($flightTime !== null) {
            return round($flightTime) . "\u{A0}ms";
        }

        return '';
    }

    public function flightRatio(): string
    {
        $flightRatio = $this->Activity->flightRatio();

        if ($flightRatio !== null) {
            return number_format(100 * $flightRatio, 1, '.', '') . "\u{A0}%";
        }

        return '';
    }

    public function impactGs(): string
    {
        return $this->formatRunScribeValues($this->Activity->impactGsLeft(), $this->Activity->impactGsRight());
    }

    public function brakingGs(): string
    {
        return $this->formatRunScribeValues($this->Activity->brakingGsLeft(), $this->Activity->brakingGsRight());
    }

    public function footstrikeType(): string
    {
        return $this->formatRunScribeValues($this->Activity->footstrikeTypeLeft(), $this->Activity->footstrikeTypeRight(), 0);
    }

    public function pronationExcursion(): string
    {
        return $this->formatRunScribeValues($this->Activity->pronationExcursionLeft(), $this->Activity->pronationExcursionRight());
    }

    protected function formatRunScribeValues(float|int|null $left, float|int|null $right, int $precision = 1): string
    {
        return $this->formatTwoPartValue(
            $left !== null ? number_format($left, $precision) : '-',
            $right !== null ? number_format($right, $precision) : '-'
        );
    }

    public function energy(): Energy
    {
        return $this->Energy ??= new Energy($this->translator, $this->Activity->energy(), $this->settings->energyUnit());
    }

    public function hrMax(): HeartRate
    {
        return $this->HRmax ??= $this->heartRate($this->Activity->hrMax());
    }

    public function hrAvg(): HeartRate
    {
        return $this->HRavg ??= $this->heartRate($this->Activity->hrAvg());
    }

    public function hrAvgActive(): HeartRate
    {
        return $this->HRavgActive ??= $this->heartRate($this->Activity->hrAvgActive());
    }

    private function heartRate(?float $value): HeartRate
    {
        return new HeartRate($value, $this->settings->athlete(), $this->settings->heartRateUnit());
    }

    public function elevation(): Elevation
    {
        return $this->Elevation ??= new Elevation($this->translator, $this->Activity->elevation(), $this->settings->distanceUnitSystem());
    }

    /**
     * @return string gradient in percent with percent sign
     */
    /**
     * @return float|null average gradient [%]
     */
    public function gradient(): ?float
    {
        $distance = $this->Activity->distance();

        return $distance > 0.0 ? round($this->Activity->elevation() / $distance / 10, 2) : null;
    }

    public function gradientInPercent(): string
    {
        $gradient = $this->gradient();

        return $gradient === null ? '-' : $gradient . "\u{A0}%";
    }

    public function weather(): Weather
    {
        return $this->Activity->weatherForUnits($this->settings->temperatureUnit(), $this->settings->distanceUnitSystem());
    }

    public function temperature(): Temperature
    {
        return new Temperature($this->translator, $this->weather()->temperature()->value(), $this->settings->temperatureUnit());
    }

    /**
     * @throws InvalidArgumentException if wind speed or temperature is unknown
     */
    public function windChillFactor(): WindChillFactor
    {
        return $this->WindChillFactor ??= new WindChillFactor(
            $this->translator,
            $this->weather()->windSpeed(),
            $this->temperature(),
            round(PaceUnit::KilometerPerHour->fromBaseUnit($this->paceInSecondsPerKilometer()), 1)
        );
    }

    public function heatIndex(): HeatIndex
    {
        return $this->HeatIndex ??= new HeatIndex(
            $this->translator,
            $this->temperature(),
            $this->weather()->humidity()
        );
    }

    /**
     * @return string corrected effective VO2max [ml/kg/min]
     */
    public function vo2max(): string
    {
        return number_format($this->settings->vo2maxCorrectionFactor() * ($this->usedVO2maxValue() ?? 0.0), 2);
    }

    /**
     * Value of used VO2max (uncorrected)
     */
    public function usedVO2maxValue(): ?float
    {
        if ($this->settings->useElevationCorrection()) {
            if ($this->Activity->vo2maxWithElevation() > 0) {
                return $this->Activity->vo2maxWithElevation();
            }
        }

        return $this->Activity->vo2maxByHeartRate();
    }

    public function effectiveVO2maxIcon(): string
    {
        $value = $this->usedVO2maxValue() * $this->settings->vo2maxIconCorrectionFactor();

        if ($value > 0) {
            return VO2maxTrend::compare($value, $this->settings->currentVO2maxShape())
                ->icon('VO<sub>2</sub>max: ' . number_format($value, 2), ! $this->Activity->usesVO2max());
        }

        return '';
    }

    public function climbScore(): string
    {
        if ($this->Activity->climbScore() !== null) {
            return number_format($this->Activity->climbScore(), 1);
        }

        return '';
    }

    public function percentageHilly(): string
    {
        if ($this->Activity->percentageHilly() !== null) {
            return (100 * $this->Activity->percentageHilly()) . "\u{A0}%";
        }

        return '';
    }

    protected function formatTwoPartValue(string $leftString, string $rightString, string $empty = '-'): string
    {
        if ($empty === $leftString && $empty === $rightString) {
            return '';
        }

        return $leftString . '/' . $rightString;
    }
}
