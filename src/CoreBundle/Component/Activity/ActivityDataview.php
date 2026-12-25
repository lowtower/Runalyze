<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\AnaerobicTrainingEffect;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Distance;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Duration;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Elevation;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Energy;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\GroundcontactBalance;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\HeartRate;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\PerformanceCondition;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\SelfEvaluationFeeling;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\StrideLength;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Temperature;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\TrainingBenefit;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\TrainingEffect;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\VerticalRatio;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\HeatIndex;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WindChillFactor;
use Runalyze\Bundle\CoreBundle\Component\Date\CalendarNames;
use Runalyze\Bundle\CoreBundle\Component\Date\LocalTime;
use Runalyze\Bundle\CoreBundle\Component\Html\StressColor;
use Runalyze\Bundle\CoreBundle\Component\Html\TooltipRenderer;
use Runalyze\Bundle\CoreBundle\Component\Search\SearchLink;
use Runalyze\Metrics\Velocity\Unit\KilometerPerHour;
use Runalyze\Model\Activity;
use Runalyze\Sports\Running\VO2max\EffectiveVO2max;
use Runalyze\Sports\Running\VO2max\EffectiveVO2maxCorrector;
use Symfony\Contracts\Translation\TranslatorInterface;

class ActivityDataview
{
    protected ?Duration $Duration = null;

    protected ?Energy $Energy = null;

    protected ?HeartRate $HRmax = null;

    protected ?HeartRate $HRavg = null;

    protected ?HeartRate $HRavgActive = null;

    protected ?EffectiveVO2max $VO2max = null;

    protected ?Cadence\AbstractCadence $Cadence = null;

    protected ?StrideLength $StrideLength = null;

    protected ?Elevation $Elevation = null;

    protected ?WindChillFactor $WindChillFactor = null;

    protected ?HeatIndex $HeatIndex = null;

    public function __construct(
        protected Activity\Entity $Activity,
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
            $hue = 128 - 64 * ($this->Activity->fitHRVscore() / 1000);
            $tooltip = TooltipRenderer::attributes($this->translator->trans('HRV score') . ': ' . round($this->Activity->fitHRVscore()));

            return '<i class="fa far fa-fw fa-dot-circle" style="color:hsl(' . min(128, max(0, round($hue))) . ',74%,44%);" ' . $tooltip . '></i>';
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
            return round($this->Activity->power()) . '&nbsp;W';
        }

        return '';
    }

    /**
     * @return string ground contact time with unit
     */
    public function groundcontact(): string
    {
        if ($this->Activity->groundcontact() > 0) {
            return round($this->Activity->groundcontact()) . '&nbsp;ms';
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
            return number_format($this->Activity->verticalOscillation() / 10, 1) . '&nbsp;cm';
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
            return round($flightTime) . '&nbsp;ms';
        }

        return '';
    }

    public function flightRatio(): string
    {
        $flightRatio = $this->Activity->flightRatio();

        if ($flightRatio !== null) {
            return number_format(100 * $flightRatio, 1, '.', '') . '&nbsp;%';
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
    public function gradientInPercent(): string
    {
        if ($this->Activity->distance() == 0) {
            return '-';
        }

        return round($this->Activity->elevation() / $this->Activity->distance() / 10, 2) . '&nbsp;&#37;';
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
            round(new KilometerPerHour()->fromBaseUnit($this->paceInSecondsPerKilometer()), 1)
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

    public function partner(): string
    {
        return htmlspecialchars($this->Activity->partner()->asString());
    }

    public function partnerAsLinks(): string
    {
        $links = [];

        foreach ($this->Activity->partner()->asArray() as $partner) {
            $links[] = SearchLink::to('partner', $partner, htmlspecialchars($partner), 'like');
        }

        return implode(', ', $links);
    }

    public function notes(): string
    {
        return nl2br(htmlspecialchars($this->Activity->notes() ?? ''));
    }

    public function vo2max(): EffectiveVO2max
    {
        return $this->VO2max ??= new EffectiveVO2max($this->usedVO2maxValue(), new EffectiveVO2maxCorrector($this->settings->vo2maxCorrectionFactor()));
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
            return (100 * $this->Activity->percentageHilly()) . '&nbsp;&#37;';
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
