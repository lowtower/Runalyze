<?php

namespace App\Component\Activity\TrainingView\Section;

use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\Cadence;
use App\Component\Activity\Data\ActivityDetails;
use App\Component\Activity\Data\TrackSeries;
use App\Component\Activity\PaceFormatter;
use App\Component\Activity\RaceResultDataview;
use App\Component\Activity\TrainingView\Box;
use App\Component\Activity\TrainingView\Box\BoxedValue;
use App\Component\Activity\TrainingView\Table\TablePauses;
use App\Component\Activity\Value\Duration;
use App\Component\Chart\Activity\ActivityChart;
use App\Component\Chart\Activity\Collector\DataCollector;
use App\Component\Chart\Activity\PowerChartFactory;
use App\Component\Chart\Activity\SensorChartFactory;
use App\Component\Chart\Activity\TemperatureChartFactory;
use App\Component\Chart\Activity\TrackChartData;
use App\Component\Chart\Activity\TrackMetricChartFactory;
use App\Component\Html\IconRenderer;
use App\Component\Search\SearchLink;
use App\Component\Sport\InternalSport;
use App\Component\Unit\PaceUnit;
use DateTime;
use Runalyze\AgeGrade\Lookup;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Markup;

/**
 * Row: Miscellaneous
 *
 * @author Hannes Christiansen
 */
class SectionMiscellaneousRow extends TrainingViewSectionRowTabbedPlot
{
    public function __construct(
        ActivityPresentationContext $Context,
        protected bool $showCadence,
        private readonly TranslatorInterface $translator
    ) {
        parent::__construct($Context);
    }

    protected function setContent(): void
    {
        $this->setBoxedValues();
    }

    /**
     * Set content right
     */
    protected function setRightContent(): void
    {
        $this->addRightContent('notes', $this->translator->trans('Additional notes'), $this->notesTemplateData());

        $this->addRightContent('fitdetails', $this->translator->trans('FIT details'), $this->fitDetailsTemplateData());

        if ($this->showCadence && $this->Context->trackdata()->has(TrackSeries::CADENCE)) {
            $activity = $this->Context->activity();
            $cadence = $activity->sportid() === $this->Context->viewSettings()->runningSport() ? new Cadence\Running(translator: $this->translator) : new Cadence\General(translator: $this->translator);

            $this->addRightContent('cadence', $this->translator->trans('Cadence plot'), new TrackMetricChartFactory($this->translator)->createCadence(
                $activity->id(),
                new DataCollector($this->Context->trackdata(), TrackSeries::CADENCE, activityView: $this->Context->activityPlotSettings()),
                $cadence,
                $activity->cadence(),
                $this->Context->viewSettings()->distanceUnitSystem(),
                new TrackChartData($this->translator)->routeDistance($this->Context)
            ));
        }

        if ($this->Context->trackdata()->has(TrackSeries::POWER)) {
            $this->addRightContent('power', $this->translator->trans('Power plot'), new PowerChartFactory($this->translator)->create(
                $this->Context,
                $this->Context->viewSettings()->distanceUnitSystem(),
                $this->Context->activityPlotSettings()->shouldSmoothCurves()
            ));
        }

        if ($this->Context->trackdata()->has(TrackSeries::TEMPERATURE)) {
            $this->addRightContent('temperature', $this->translator->trans('Temperature plot'), $this->temperatureChart());
        }

        if ($this->Context->trackdata()->has(TrackSeries::PERFORMANCE_CONDITION)) {
            $this->addRightContent('performancecondition', $this->translator->trans('Performance condition'), new SensorChartFactory($this->translator)->createPerformanceCondition(
                $this->Context,
                $this->Context->viewSettings()->distanceUnitSystem(),
                $this->Context->activityPlotSettings()->shouldSmoothCurves()
            ));
        }

        $trackdata = $this->Context->trackdata();
        if ($trackdata->has(TrackSeries::SMO2_0)
            || $trackdata->has(TrackSeries::SMO2_1)
            || $trackdata->has(TrackSeries::THB_0)
            || $trackdata->has(TrackSeries::THB_1)) {
            $this->addRightContent('smo2AndThb', $this->translator->trans('SmO2') . ' / ' . $this->translator->trans('THb'), new SensorChartFactory($this->translator)->createMuscleOxygenation(
                $this->Context,
                $this->Context->viewSettings()->distanceUnitSystem(),
                $this->Context->activityPlotSettings()->shouldSmoothCurves()
            ));
        }

        // #TSC pauses
        if ($this->Context->trackdata()->has(TrackSeries::PAUSES)) {
            $Table = new TablePauses($this->Context, $this->translator);
            $this->addRightContent('pauses', $this->translator->trans('Pausen'), $Table->templateData());
        }
    }

    private function temperatureChart(): ActivityChart
    {
        $trackdata = $this->Context->trackdata();
        $routeDistance = new TrackChartData($this->translator)->routeDistance($this->Context);

        return new TemperatureChartFactory($this->translator)->create(
            $this->Context->activity()->id(),
            new DataCollector($trackdata, TrackSeries::TEMPERATURE, activityView: $this->Context->activityPlotSettings()),
            $this->Context->viewSettings()->temperatureUnit(),
            $this->Context->viewSettings()->distanceUnitSystem(),
            $this->Context->activityPlotSettings()->shouldSmoothCurves(),
            $routeDistance
        );
    }

    protected function setBoxedValues(): void
    {
        $this->addDateAndTime();
        $this->addRPE();
        $this->addCadenceAndPower();
        $this->addStrokeandSwolf();
        $this->addWeather();
        $this->addTags();
        $this->addEquipment();
        $this->addTrainingPartner();
        $this->addSmo2AndThb();
        $this->addTotalCycles();
    }

    protected function addDateAndTime(): void
    {
        $Date = new BoxedValue($this->Context->dataview()->date(), '', $this->translator->trans('Date'));

        if ($this->Context->dataview()->daytime() !== '') {
            $Daytime = new BoxedValue($this->Context->dataview()->daytime(), '', $this->translator->trans('Time of day'));
            $Daytime->defineAsFloatingBlock('w50');
            $Date->defineAsFloatingBlock('w50');

            $this->BoxedValues[] = $Date;
            $this->BoxedValues[] = $Daytime;
        } else {
            $Date->defineAsFloatingBlock('w100');
            $this->BoxedValues[] = $Date;
        }
    }

    protected function addCadenceAndPower(): void
    {
        if ($this->showCadence && $this->Context->activity()->cadence() > 0) {
            $Cadence = new BoxedValue(BoxedValue::valueOrDash($this->Context->dataview()->cadence()->value()), $this->Context->dataview()->cadence()->unitAsString(), $this->Context->dataview()->cadence()->label());
            $Cadence->defineAsFloatingBlock('w50');

            $TotalCadence = new Box\TotalCadence($this->Context, $this->translator);
            $TotalCadence->defineAsFloatingBlock('w50');

            $this->BoxedValues[] = $Cadence;
            $this->BoxedValues[] = $TotalCadence;

            if ($this->Context->activity()->strideLength() > 0) {
                $StrideLength = new Box\StrideLength($this->Context);
                $StrideLength->defineAsFloatingBlock('w50');

                $this->BoxedValues[] = $StrideLength;
            }
        }

        if ($this->Context->activity()->power() > 0) {
            $icon = $this->Context->activity()
                ->isPowerCalculated() ? IconRenderer::render('fa-bolt unimportant atRight', $this->translator->trans('This value has been calculated.')) : '';
            $Power = new BoxedValue((string) $this->Context->activity()->power(), 'W', 'Ø ' . $this->translator->trans('Power'), $icon);
            $Power->defineAsFloatingBlock('w50');

            $this->BoxedValues[] = $Power;
        }
    }

    /*
     * Add swolf and total strokes
     */
    protected function addStrokeandSwolf(): void
    {
        if ($this->Context->hasSwimdata() && ($this->Context->activity()->totalStrokes() > 0 || $this->Context->activity()->swolf() > 0)) {
            if ($this->Context->activity()->totalStrokes() > 0) {
                $Strokes = new BoxedValue((string) $this->Context->activity()->totalStrokes(), '', $this->translator->trans('Strokes'));
                $Strokes->defineAsFloatingBlock('w50');
                $this->BoxedValues[] = $Strokes;
            }

            if ($this->Context->activity()->swolf() > 0) {
                $Swolf = new BoxedValue((string) $this->Context->activity()->swolf(), '', $this->translator->trans('Swolf'));
                $Swolf->defineAsFloatingBlock('w50');
                $this->BoxedValues[] = $Swolf;
            }

            if ($this->Context->swimdata()->poollength() > 0) {
                $PoolLength = new Box\PoolLength($this->Context, $this->translator);
                $PoolLength->defineAsFloatingBlock('w50');
                $this->BoxedValues[] = $PoolLength;
            }
        }
    }

    protected function addRunningDynamics(): void
    {
        if ($this->Context->activity()->groundcontact() > 0 || $this->Context->activity()->verticalOscillation() > 0) {
            $Contact = new BoxedValue(BoxedValue::valueOrDash($this->Context->activity()->groundcontact()), 'ms', $this->translator->trans('Ground contact'));
            $Contact->defineAsFloatingBlock('w50');

            $Oscillation = new BoxedValue(BoxedValue::valueOrDash(round($this->Context->activity()->verticalOscillation() / 10, 1)), 'cm', $this->translator->trans('Vertical oscillation'));
            $Oscillation->defineAsFloatingBlock('w50');

            $this->BoxedValues[] = $Contact;
            $this->BoxedValues[] = $Oscillation;
        }
    }

    protected function addWeather(): void
    {
        $WeatherObject = $this->Context->dataview()->weather();

        if (! $WeatherObject->isEmpty()) {
            $Temperature = $WeatherObject->temperature();
            $Weather = new BoxedValue($WeatherObject->condition()->trans($this->translator), '', $this->translator->trans('Weather condition'), $WeatherObject->condition()->icon($this->Context->activity()->isNight()));
            $Weather->defineAsFloatingBlock('w50');

            $Temp = new BoxedValue($Temperature->string(false, false), $Temperature->unit(), $this->translator->trans('Temperature'));
            $Temp->defineAsFloatingBlock('w50');

            $this->BoxedValues[] = $Weather;
            $this->BoxedValues[] = $Temp;

            if (! $WeatherObject->windSpeed()->isUnknown()) {
                $WindSpeed = new Box\WeatherWindSpeed($this->Context);
                $WindSpeed->defineAsFloatingBlock('w50');
                $this->BoxedValues[] = $WindSpeed;
            }

            if (! $WeatherObject->windDegree()->isUnknown()) {
                $WindDegree = new Box\WeatherWindDegree($this->Context, $this->translator);
                $WindDegree->defineAsFloatingBlock('w50');
                $this->BoxedValues[] = $WindDegree;
            }

            if (! $WeatherObject->humidity()->isUnknown()) {
                $Humidity = new Box\WeatherHumidity($this->Context);
                $Humidity->defineAsFloatingBlock('w50');
                $this->BoxedValues[] = $Humidity;
            }

            if (! $WeatherObject->pressure()->isUnknown()) {
                $Pressure = new Box\WeatherPressure($this->Context);
                $Pressure->defineAsFloatingBlock('w50');
                $this->BoxedValues[] = $Pressure;
            }

            if (! $WeatherObject->windSpeed()->isUnknown() && ! $WeatherObject->temperature()->isEmpty() && $this->Context->activity()->distance() > 0 && $this->Context->activity()->duration() > 0) {
                $WindChill = new Box\WeatherWindChillFactor($this->Context);
                $WindChill->defineAsFloatingBlock('w50');
                $this->BoxedValues[] = $WindChill;
            }

            if (! $WeatherObject->temperature()->isEmpty() && ! $WeatherObject->humidity()->isUnknown()) {
                $heatIndexObject = $this->Context->dataview()
                    ->heatIndex();
                $heatIndexValue = $heatIndexObject->value();
                $HeatIndex = new BoxedValue($heatIndexValue === null ? '-' : (string) round($heatIndexValue, 1), $heatIndexObject->unit(), $heatIndexObject->label(), $heatIndexObject->getIcon());
                $HeatIndex->defineAsFloatingBlock('w50');
                $this->BoxedValues[] = $HeatIndex;
            }
        }
    }

    protected function addEquipment(): void
    {
        $Types = [];
        $Equipment = $this->Context->equipment();

        foreach ($Equipment as $Object) {
            $Types[$Object->typeId][] = $this->searchLink($Object->name, 'equipmentid', $Object->id);
        }

        foreach ($Types as $typeid => $links) {
            $Value = new BoxedValue($links, '', $this->Context->equipmentTypeName($typeid));
            $Value->defineAsFloatingBlock('w100 flexible-height');

            $this->BoxedValues[] = $Value;
        }
    }

    protected function addTags(): void
    {
        $Links = [];
        $SelectedTags = $this->Context->tags();

        foreach ($SelectedTags as $Object) {
            $Links[] = $this->searchLink('#' . $Object->name, 'tagid', $Object->id);
        }

        if ($Links !== []) {
            $Value = new BoxedValue($Links, '', $this->translator->trans('Tags'));
            $Value->defineAsFloatingBlock('w100 flexible-height');

            $this->BoxedValues[] = $Value;
        }
    }

    protected function addTrainingPartner(): void
    {
        if ($this->Context->activity()->partners() !== []) {
            $partners = array_map(
                fn (string $partner): array => $this->searchLink($partner, 'partner', $partner, 'like'),
                array_values($this->Context->activity()->partners())
            );
            $TrainingPartner = new BoxedValue($partners, '', $this->translator->trans('Training partner'));
            $TrainingPartner->defineAsFloatingBlock('w100 flexible-height');

            $this->BoxedValues[] = $TrainingPartner;
        }
    }

    protected function addSmo2AndThb(): void
    {
        if ($this->Context->trackdata()->totalTime() <= 0) {
            return;
        }

        if ($this->Context->trackdata()->has(TrackSeries::SMO2_0)) {
            $Smo2_0 = new Box\Smo2($this->Context, $this->translator);
            $Smo2_0->defineAsFloatingBlock('w50');
            $this->BoxedValues[] = $Smo2_0;
        }

        if ($this->Context->trackdata()->has(TrackSeries::SMO2_1)) {
            $Smo2_1 = new Box\Smo2($this->Context, $this->translator, 1);
            $Smo2_1->defineAsFloatingBlock('w50');
            $this->BoxedValues[] = $Smo2_1;
        }

        if ($this->Context->trackdata()->has(TrackSeries::THB_0)) {
            $Thb_0 = new Box\Thb($this->Context, $this->translator);
            $Thb_0->defineAsFloatingBlock('w50');
            $this->BoxedValues[] = $Thb_0;
        }

        if ($this->Context->trackdata()->has(TrackSeries::THB_1)) {
            $Thb_1 = new Box\Thb($this->Context, $this->translator, 1);
            $Thb_1->defineAsFloatingBlock('w50');
            $this->BoxedValues[] = $Thb_1;
        }
    }

    /**
     * Notes tab, template data for activity/training_view/notes.html.twig
     *
     * @return array<string, mixed>
     */
    protected function notesTemplateData(): array
    {
        $creationAndModification = $this->creationAndModificationTemplateData();
        $weather = $this->Context->dataview()->weather();

        return [
            'template' => 'activity/training_view/notes.html.twig',
            'race_result' => $this->raceResultTemplateData(),
            'notes_label' => $this->translator->trans('Notes') . ':',
            'notes' => $this->Context->activity()->notes(),
            'weather_source' => $weather->sourceIsKnown()
                ? new Markup(sprintf($this->translator->trans('Source of weather data: %s'), $weather->sourceAsString()), 'UTF-8')
                : null,
            'created' => $creationAndModification['created'],
            'modified' => $creationAndModification['modified'],
        ];
    }

    /**
     * Race result block for the notes tab
     *
     * @return array<string, mixed>|null
     */
    protected function raceResultTemplateData(): ?array
    {
        if (! $this->Context->hasRaceResult()) {
            return null;
        }

        $raceResult = $this->Context->raceResult();
        $lookup = $this->Context->ageGradeLookup();
        $ageGradeItem = null;
        $officialDistance = $raceResult->officialDistance;

        if ($lookup instanceof Lookup
            && $this->Context->sport()->internalSport === InternalSport::Running
            && $officialDistance >= $lookup->getMinimalDistance()
            && $raceResult->officialTime >= 1
        ) {
            $ageGrade = $lookup->getAgeGrade($officialDistance, (int) $raceResult->officialTime, $this->Context->ageGradeYearsAgo());
            $standards = '';
            $ageStandard = $ageGrade->getAgeStandard();
            $openStandard = $ageGrade->getOpenStandard();

            if ($ageStandard !== null && $openStandard !== null) {
                $standards
                    = $this->translator->trans('Age standard') . ': ' . Duration::format($ageStandard) . ', '
                    . $this->translator->trans('Open standard') . ': ' . Duration::format($openStandard) . '<br>'
                    . '<small><em>' . sprintf($this->translator->trans('via tables by %s'), 'Alan Jones / WMA / USATF') . '</em></small>';
            }

            $ageGradeItem = [
                'label' => $this->translator->trans('Age grade'),
                'content' => new Markup(number_format(100 * $ageGrade->getPerformance(), 2) . ' % ' . IconRenderer::render('fa-info-circle', $standards), 'UTF-8'),
            ];
        }

        $RaceResultView = new RaceResultDataview($raceResult);

        $items = [];

        if ($raceResult->officialDistance) {
            $items[] = [
                'label' => $this->translator->trans('Official distance'),
                'content' => new Markup($this->Context->dataview()->formatDistance($raceResult->officialDistance), 'UTF-8'),
            ];
        }

        if ($raceResult->officialTime) {
            $items[] = [
                'label' => $this->translator->trans('Official time'),
                'content' => $RaceResultView->officialTime()->competitionString(),
            ];
        }

        if ($ageGradeItem !== null) {
            $items[] = $ageGradeItem;
        }

        if ($raceResult->placeTotal) {
            $items[] = [
                'label' => $this->translator->trans('Place overall'),
                'content' => $RaceResultView->placementTotalWithParticipants(),
            ];
        }

        if ($raceResult->placeAgeclass) {
            $items[] = [
                'label' => $this->translator->trans('Place age group'),
                'content' => $RaceResultView->placementAgeClassWithParticipants(),
            ];
        }

        if ($raceResult->placeGender) {
            $items[] = [
                'label' => $this->translator->trans('Place gender'),
                'content' => $RaceResultView->placementGenderWithParticipants(),
            ];
        }

        return [
            'title' => $this->translator->trans('Race Result') . ':',
            'items' => $items,
        ];
    }

    /**
     * Creation and modification times for the notes tab
     *
     * @return array{created: ?Markup, modified: ?Markup}
     */
    protected function creationAndModificationTemplateData(): array
    {
        if ($this->Context->isShared()) {
            return [
                'created' => null,
                'modified' => null,
            ];
        }

        $created = $this->Context->activity()
            ->get(ActivityDetails::TIMESTAMP_CREATED);
        $edited = $this->Context->activity()
            ->get(ActivityDetails::TIMESTAMP_EDITED);

        if ($created == 0 && $edited == 0) {
            return [
                'created' => null,
                'modified' => null,
            ];
        }

        $createdDate = new DateTime();
        $createdDate->setTimestamp((int) $created);

        $createdText = ($created == 0) ? null : new Markup(sprintf(
            $this->translator->trans('You created this training on <strong>%s</strong> at <strong>%s</strong>.'),
            $createdDate->format('d.m.Y'),
            $createdDate->format('H:i')
        ), 'UTF-8');

        $editedDate = new DateTime();
        $editedDate->setTimestamp((int) $edited);

        $editedText = ($edited == 0) ? null : new Markup(sprintf(
            $this->translator->trans('Last modification on <strong>%s</strong> at <strong>%s</strong>.'),
            $editedDate->format('d.m.Y'),
            $editedDate->format('H:i')
        ), 'UTF-8');

        return [
            'created' => $createdText,
            'modified' => $editedText,
        ];
    }

    /**
     * FIT details tab, template data for activity/training_view/fitdetails.html.twig
     * #TSC add FIT file data as a new panel/sheet
     *
     * @return array<string, mixed>
     */
    protected function fitDetailsTemplateData(): array
    {
        $activity = $this->Context->activity();

        $thresholdHeartRate = $activity->fitLactateThresholdHR() ?: null;
        $thresholdSpeed = $activity->fitLactateThresholdPace();
        $thresholdPace = null;
        if ($thresholdSpeed !== null && $thresholdSpeed > 0.0) {
            $secondsPerKilometer = round(PaceUnit::MeterPerSecond->toBaseUnit($thresholdSpeed));
            $thresholdPace = new PaceFormatter($this->Context->sport()->paceUnit)->format($secondsPerKilometer);
        }

        $lt = $thresholdHeartRate === null && $thresholdPace === null
            ? '-'
            : ($thresholdHeartRate ?? '-') . ' | ' . ($thresholdPace ?? '-');

        return [
            'template' => 'activity/training_view/fitdetails.html.twig',
            'header' => $this->translator->trans('FIT data from the file') . ':',
            'rows' => [
                [
                    'desc' => $this->translator->trans('Total ascent') . ' (m):',
                    'value' => $activity->fitTotalAscent() != null ? $activity->fitTotalAscent() : '-',
                ],
                [
                    'desc' => $this->translator->trans('Total descent') . ' (m):',
                    'value' => $activity->fitTotalDescent() != null ? $activity->fitTotalDescent() : '-',
                ],
                [
                    'desc' => $this->translator->trans('VO2max') . ':',
                    'glossary' => 'vo2max',
                    'value' => $activity->fitVO2maxEstimate() != null ? $activity->fitVO2maxEstimate() : '-',
                ],
                [
                    'desc' => $this->translator->trans('Recovery time') . ' (h):',
                    'value' => $activity->fitRecoveryTime() != null ? round($activity->fitRecoveryTime() / 60, 1) : '-',
                ],
                [
                    'desc' => $this->translator->trans('New lactate threshold (bpm | pace)') . ':',
                    'value' => $lt,
                ],
                [
                    'desc' => $this->translator->trans('Heart rate variability') . ':',
                    'glossary' => 'hrv',
                    'value' => $activity->fitHRVscore() != null ? $activity->fitHRVscore() : '-',
                ],
                [
                    'desc' => $this->translator->trans('Performance condition (start)') . ':',
                    'glossary' => 'performance-condition',
                    'value' => $activity->fitPerformanceCondition() != null ? sprintf('%+d', $activity->fitPerformanceCondition() - 100) : '-',
                ],
                [
                    'desc' => $this->translator->trans('Performance condition (end)') . ':',
                    'glossary' => 'performance-condition',
                    'value' => $activity->fitPerformanceConditionEnd() != null ? sprintf('%+d', $activity->fitPerformanceConditionEnd() - 100) : '-',
                ],
                [
                    'desc' => $this->translator->trans('Maximum heart rate') . ' (bpm):',
                    'value' => $activity->maxHrUser() != null ? $activity->maxHrUser() : '-',
                ],
                [
                    'desc' => $this->translator->trans('Training effect benefit') . ':',
                    'glossary' => 'training-effect',
                    'value' => new Markup($this->Context->dataview()->fitTrainingEffectBenefit() ?: '-', 'UTF-8'),
                ],
                [
                    'desc' => $this->translator->trans('(Aerob) Training Effect') . ':',
                    'glossary' => 'training-effect',
                    'value' => $activity->fitTrainingEffect() != null ? $activity->fitTrainingEffect() : '-',
                ],
                [
                    'desc' => $this->translator->trans('Anaerob Training Effect') . ':',
                    'glossary' => 'training-effect',
                    'value' => $activity->fitAnaerobicTrainingEffect() != null ? $activity->fitAnaerobicTrainingEffect() : '-',
                ],
                [
                    'desc' => $this->translator->trans('Recorded with') . ':',
                    'value' => $activity->creator() != null ? $activity->creator() : '-',
                ],
                [
                    'desc' => $this->translator->trans('Recording details') . ':',
                    'value' => $activity->creatorDetails() != null ? $activity->creatorDetails() : '-',
                ],
                [
                    'desc' => $this->translator->trans('Avg / max respiration rate') . ' (brpm):',
                    'value' => $activity->avgRespirationRate() != null
                                        ? $activity->avgRespirationRate() . ' / ' . $activity->maxRespirationRate() : '- / -',
                ],
                [
                    'desc' => $this->translator->trans('Perceived effort') . ' (1-10):',
                    'glossary' => 'self-evaluation',
                    'value' => $activity->fitSelfEvaluationPerceivedEffort() != null ? $activity->fitSelfEvaluationPerceivedEffort() : '-',
                ],
                [
                    'desc' => $this->translator->trans('Feeling') . ' (1-5):',
                    'glossary' => 'self-evaluation',
                    'value' => $this->Context->dataview()->selfEvaluationFeeling() ?: '-',
                ],
                [
                    'desc' => $this->translator->trans('Training load') . ':',
                    'glossary' => 'training_load_peak',
                    'value' => $activity->fitLoadPeak() != null ? $activity->fitLoadPeak() : '-',
                ],
                [
                    'desc' => $this->translator->trans('Running time') . ':',
                    'glossary' => 'detection_run_walk',
                    'value' => $this->getFormattedSeconds($activity->fitRunTime()),
                ],
                [
                    'desc' => $this->translator->trans('Walking time') . ':',
                    'glossary' => 'detection_run_walk',
                    'value' => $this->getFormattedSeconds($activity->fitWalkTime()),
                ],
                [
                    'desc' => $this->translator->trans('Idle time') . ':',
                    'glossary' => 'detection_run_walk',
                    'value' => $this->getFormattedSeconds($activity->fitStandTime()),
                ],
                [
                    'desc' => $this->translator->trans('Sweat loss') . ' (ml):',
                    'value' => $activity->fitSweatLoss() != null ? $activity->fitSweatLoss() : '-',
                ],
                [
                    'desc' => $this->translator->trans('Energy') . ' ' . $this->translator->trans('Resting') . ' (kcal):',
                    'value' => $activity->energyInRest() != null ? $activity->energyInRest() : '-',
                ],
            ],
        ];
    }

    /**
     * @return array{text: string, url: string|null} without a link for visitors of a shared activity
     */
    private function searchLink(string $text, string $key, int|string|null $value, string $sign = ''): array
    {
        return [
            'text' => $text,
            'url' => $this->Context->isShared() ? null : SearchLink::urlFor($key, $value, $sign),
        ];
    }

    protected function getFormattedSeconds(?int $seconds): string
    {
        if (isset($seconds)) {
            return Duration::format($seconds) . 's';
        }

        return '-';
    }

    /**
     * Add: RPE
     */
    protected function addRPE(): void
    {
        if ($this->Context->activity()->rpe()) {
            $this->BoxedValues[] = new Box\RPE($this->Context, $this->translator);
        }
    }

    /**
     * Add: Cycles #TSC
     */
    protected function addTotalCycles(): void
    {
        if ($this->Context->activity()->totalCycles()) {
            $box = new Box\TotalCycles($this->Context);
            $box->defineAsFloatingBlock('w50');
            $this->BoxedValues[] = $box;
        }
    }
}
