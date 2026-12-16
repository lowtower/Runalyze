<?php

/**
 * This file contains class::SectionMiscellaneousRow
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Activity as runActivity;
use Runalyze\Activity\Duration;
use Runalyze\Activity\Temperature;
use Runalyze\AgeGrade\Lookup;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\PaceFormatter;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\ActivityChart;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollector;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\PowerChartFactory;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\SensorChartFactory;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\TemperatureChartFactory;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\TrackChartData;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\TrackMetricChartFactory;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Configuration;
use Runalyze\Data\Cadence;
use Runalyze\Metrics\Velocity\Unit\MeterPerSecond;
use Runalyze\Model\Trackdata;
use Runalyze\Profile\Sport\SportProfile;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View;
use Runalyze\View\Activity;
use Runalyze\View\Activity\Box;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Row: Miscellaneous
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionMiscellaneousRow extends TrainingViewSectionRowTabbedPlot
{
    private readonly TranslatorInterface $translator;

    /**
     * @param bool $showCadence
     */
    public function __construct(
        ?ActivityPresentationContext $Context = null,
        protected $showCadence = true,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($Context, $translator);
    }

    protected function setContent()
    {
        $this->setBoxedValues();
    }

    /**
     * Set content right
     */
    protected function setRightContent()
    {
        $this->addRightContent('notes', $this->translator->trans('Additional notes'), $this->notesTemplateData());

        $this->addRightContent('fitdetails', $this->translator->trans('FIT details'), $this->fitDetailsTemplateData());

        if ($this->showCadence && $this->Context->trackdata()->has(Trackdata\Entity::CADENCE)) {
            $activity = $this->Context->activity();
            $cadence = $activity->sportid() === ($this->Context->configuration()?->getGeneral()->getRunningSport() ?? Configuration::General($this->translator)->runningSport()) ? new Cadence\Running(translator: $this->translator) : new Cadence\General(translator: $this->translator);

            $this->addRightContent('cadence', $this->translator->trans('Cadence plot'), new TrackMetricChartFactory($this->translator)->createCadence(
                $activity->id(),
                new DataCollector($this->Context->trackdata(), Trackdata\Entity::CADENCE, $this->translator, activityView: $this->Context->activityPlotSettings()),
                $cadence,
                $activity->cadence(),
                $this->Context->configuration()?->getGeneral()->getDistanceUnitSystem() ?? Configuration::General($this->translator)->distanceUnitSystem(),
                new TrackChartData($this->translator)->routeDistance($this->Context)
            ));
        }

        if ($this->Context->trackdata()->has(Trackdata\Entity::POWER)) {
            $this->addRightContent('power', $this->translator->trans('Power plot'), new PowerChartFactory($this->translator)->create(
                $this->Context,
                $this->Context->configuration()?->getGeneral()->getDistanceUnitSystem() ?? Configuration::General($this->translator)->distanceUnitSystem(),
                $this->Context->configuration()?->getActivityView()->shouldSmoothCurves() ?? Configuration::ActivityView($this->translator)->smoothCurves()
            ));
        }

        if ($this->Context->trackdata()->has(Trackdata\Entity::TEMPERATURE)) {
            $this->addRightContent('temperature', $this->translator->trans('Temperature plot'), $this->temperatureChart());
        }

        if ($this->Context->trackdata()->has(Trackdata\Entity::PERFORMANCE_CONDITION)) {
            $this->addRightContent('performancecondition', $this->translator->trans('Leistungszustand'), new SensorChartFactory($this->translator)->createPerformanceCondition(
                $this->Context,
                $this->Context->configuration()?->getGeneral()->getDistanceUnitSystem() ?? Configuration::General($this->translator)->distanceUnitSystem(),
                $this->Context->configuration()?->getActivityView()->shouldSmoothCurves() ?? Configuration::ActivityView($this->translator)->smoothCurves()
            ));
        }

        $trackdata = $this->Context->trackdata();
        if ($trackdata->has(Trackdata\Entity::SMO2_0)
            || $trackdata->has(Trackdata\Entity::SMO2_1)
            || $trackdata->has(Trackdata\Entity::THB_0)
            || $trackdata->has(Trackdata\Entity::THB_1)) {
            $this->addRightContent('smo2AndThb', $this->translator->trans('SmO2') . ' / ' . $this->translator->trans('THb'), new SensorChartFactory($this->translator)->createMuscleOxygenation(
                $this->Context,
                $this->Context->configuration()?->getGeneral()->getDistanceUnitSystem() ?? Configuration::General($this->translator)->distanceUnitSystem(),
                $this->Context->configuration()?->getActivityView()->shouldSmoothCurves() ?? Configuration::ActivityView($this->translator)->smoothCurves()
            ));
        }

        // #TSC pauses
        if ($this->Context->trackdata()->has(Trackdata\Entity::PAUSES)) {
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
            new DataCollector($trackdata, Trackdata\Entity::TEMPERATURE, $this->translator, activityView: $this->Context->activityPlotSettings()),
            $this->Context->configuration()?->getGeneral()->getTemperatureUnit() ?? Configuration::General($this->translator)->temperatureUnit(),
            $this->Context->configuration()?->getGeneral()->getDistanceUnitSystem() ?? Configuration::General($this->translator)->distanceUnitSystem(),
            $this->Context->configuration()?->getActivityView()->shouldSmoothCurves() ?? Configuration::ActivityView($this->translator)->smoothCurves(),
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

    protected function addDateAndTime()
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

    protected function addCadenceAndPower()
    {
        if ($this->showCadence && $this->Context->activity()->cadence() > 0) {
            $Cadence = new BoxedValue(Helper::Unknown($this->Context->dataview()->cadence()->value(), '-'), $this->Context->dataview()->cadence()->unitAsString(), $this->Context->dataview()->cadence()->label());
            $Cadence->defineAsFloatingBlock('w50');

            $TotalCadence = new Box\TotalCadence($this->Context, $this->translator);
            $TotalCadence->defineAsFloatingBlock('w50');

            $this->BoxedValues[] = $Cadence;
            $this->BoxedValues[] = $TotalCadence;

            if ($this->Context->activity()->strideLength() > 0) {
                $StrideLength = new Activity\Box\StrideLength($this->Context);
                $StrideLength->defineAsFloatingBlock('w50');

                $this->BoxedValues[] = $StrideLength;
            }
        }

        if ($this->Context->activity()->power() > 0) {
            $icon = $this->Context->activity()
                ->isPowerCalculated() ? '<i rel="tooltip" class="unimportant fa fa-fw fa-bolt atRight" title="' . $this->translator->trans('This value has been calculated.') . '"></i>' : '';
            $Power = new BoxedValue((string) $this->Context->activity()->power(), 'W', '&#216; ' . $this->translator->trans('Power'), $icon);
            $Power->defineAsFloatingBlock('w50');

            $this->BoxedValues[] = $Power;
        }
    }

    /*
     * Add swolf and total strokes
     */
    protected function addStrokeandSwolf()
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

    protected function addRunningDynamics()
    {
        if ($this->Context->activity()->groundcontact() > 0 || $this->Context->activity()->verticalOscillation() > 0) {
            $Contact = new BoxedValue(Helper::Unknown($this->Context->activity()->groundcontact(), '-'), 'ms', $this->translator->trans('Ground contact'));
            $Contact->defineAsFloatingBlock('w50');

            $Oscillation = new BoxedValue(Helper::Unknown(round($this->Context->activity()->verticalOscillation() / 10, 1), '-'), 'cm', $this->translator->trans('Vertical oscillation'));
            $Oscillation->defineAsFloatingBlock('w50');

            $this->BoxedValues[] = $Contact;
            $this->BoxedValues[] = $Oscillation;
        }
    }

    protected function addWeather()
    {
        $WeatherObject = $this->Context->activity()
            ->weather();

        if (! $WeatherObject->isEmpty()) {
            $WeatherIcon = $WeatherObject->condition()
                ->icon();

            if ($this->Context->activity()->isNight()) {
                $WeatherIcon->setAsNight();
            }

            $Temperature = $this->Context->configuration() instanceof RunalyzeConfigurationList
                ? $this->Context->dataview()->temperature()
                : new Temperature($WeatherObject->temperature()->value(), translator: $this->translator);
            $Weather = new BoxedValue($WeatherObject->condition()->string(), '', $this->translator->trans('Weather condition'), $WeatherIcon->code());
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
                $HeatIndex = new BoxedValue(Helper::Unknown(round($heatIndexObject->value(), 1), '-'), $heatIndexObject->unit(), $heatIndexObject->label(), $heatIndexObject->getIcon());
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
            $name = htmlspecialchars($Object->name());
            $Link = $this->Context->isShared() ? $name : SearchLink::to('equipmentid', $Object->id(), $name);

            if (isset($Types[$Object->typeid()])) {
                $Types[$Object->typeid()][] = $Link;
            } else {
                $Types[$Object->typeid()] = [$Link];
            }
        }

        foreach ($Types as $typeid => $links) {
            $Type = $this->Context->equipmentType($typeid);

            $Value = new BoxedValue(implode(', ', $links), '', htmlspecialchars($Type->name()));
            $Value->defineAsFloatingBlock('w100 flexible-height');

            $this->BoxedValues[] = $Value;
        }
    }

    protected function addTags(): void
    {
        $Links = [];
        $SelectedTags = $this->Context->tags();

        foreach ($SelectedTags as $Object) {
            $tag = '#' . htmlspecialchars($Object->tag());
            $Links[] = $this->Context->isShared() ? $tag : SearchLink::to('tagid', $Object->id(), $tag);
        }

        if ($Links !== []) {
            $Value = new BoxedValue(implode(', ', $Links), '', $this->translator->trans('Tags'));
            $Value->defineAsFloatingBlock('w100 flexible-height');

            $this->BoxedValues[] = $Value;
        }
    }

    protected function addTrainingPartner()
    {
        if (! $this->Context->activity()->partner()->isEmpty()) {
            $dataview = $this->Context->dataview();
            $partner = $this->Context->isShared() ? $dataview->partner() : $dataview->partnerAsLinks();
            $TrainingPartner = new BoxedValue($partner, '', $this->translator->trans('Training partner'));
            $TrainingPartner->defineAsFloatingBlock('w100 flexible-height');

            $this->BoxedValues[] = $TrainingPartner;
        }
    }

    protected function addSmo2AndThb()
    {
        if ($this->Context->trackdata()->has(Trackdata\Entity::SMO2_0)) {
            $Smo2_0 = new Box\Smo2($this->Context, $this->translator);
            $Smo2_0->defineAsFloatingBlock('w50');
            $this->BoxedValues[] = $Smo2_0;
        }

        if ($this->Context->trackdata()->has(Trackdata\Entity::SMO2_1)) {
            $Smo2_1 = new Box\Smo2($this->Context, $this->translator, 1);
            $Smo2_1->defineAsFloatingBlock('w50');
            $this->BoxedValues[] = $Smo2_1;
        }

        if ($this->Context->trackdata()->has(Trackdata\Entity::THB_0)) {
            $Thb_0 = new Box\Thb($this->Context, $this->translator);
            $Thb_0->defineAsFloatingBlock('w50');
            $this->BoxedValues[] = $Thb_0;
        }

        if ($this->Context->trackdata()->has(Trackdata\Entity::THB_1)) {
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

        return [
            'template' => 'activity/training_view/notes.html.twig',
            'race_result' => $this->raceResultTemplateData(),
            'notes_label' => $this->translator->trans('Notes') . ':',
            'notes' => $this->Context->activity()->notes() != '' ? $this->Context->dataview()->notes() : null,
            'weather_source' => $this->Context->activity()->weather()->sourceIsKnown()
                ? sprintf($this->translator->trans('Source of weather data: %s'), $this->Context->activity()->weather()->sourceAsString())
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

        if ($lookup instanceof Lookup
            && $this->Context->sport()->getInternalProfileEnum() === SportProfile::RUNNING
            && $raceResult->officialDistance() >= $lookup->getMinimalDistance()
            && $raceResult->officialTime() >= 1
        ) {
            $ageGrade = $lookup->getAgeGrade($raceResult->officialDistance(), (int) $raceResult->officialTime(), $this->Context->ageGradeYearsAgo());
            $ageGradeIcon = new View\Icon('fa-info-circle');
            $ageGradeIcon->setTooltip(
                $this->translator->trans('Age standard') . ': ' . Duration::format($ageGrade->getAgeStandard()) . ', '
                . $this->translator->trans('Open standard') . ': ' . Duration::format($ageGrade->getOpenStandard()) . '<br>'
                . '<small><em>' . sprintf($this->translator->trans('via tables by %s'), 'Alan Jones / WMA / USATF') . '</em></small>'
            );

            $ageGradeItem = [
                'label' => $this->translator->trans('Age grade'),
                'content' => number_format(100 * $ageGrade->getPerformance(), 2) . ' &#37; ' . $ageGradeIcon->code(),
            ];
        }

        $RaceResultView = new View\RaceResult\Dataview($raceResult, $this->translator);

        $items = [];

        if ($raceResult->officialDistance()) {
            $items[] = [
                'label' => $this->translator->trans('Official distance'),
                'content' => $this->Context->dataview()->formatDistance($raceResult->officialDistance()),
            ];
        }

        if ($raceResult->officialTime()) {
            $items[] = [
                'label' => $this->translator->trans('Official time'),
                'content' => $RaceResultView->officialTime()->string(Duration::FORMAT_COMPETITION),
            ];
        }

        if ($ageGradeItem !== null) {
            $items[] = $ageGradeItem;
        }

        if ($raceResult->placeTotal()) {
            $items[] = [
                'label' => $this->translator->trans('Place overall'),
                'content' => $RaceResultView->placementTotalWithParticipants(),
            ];
        }

        if ($raceResult->placeAgeclass()) {
            $items[] = [
                'label' => $this->translator->trans('Place age group'),
                'content' => $RaceResultView->placementAgeClassWithParticipants(),
            ];
        }

        if ($raceResult->placeGender()) {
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
     * @return array{created: ?string, modified: ?string}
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
            ->get(\Runalyze\Model\Activity\Entity::TIMESTAMP_CREATED);
        $edited = $this->Context->activity()
            ->get(\Runalyze\Model\Activity\Entity::TIMESTAMP_EDITED);

        if ($created == 0 && $edited == 0) {
            return [
                'created' => null,
                'modified' => null,
            ];
        }

        $createdDate = new \DateTime();
        $createdDate->setTimestamp($created);

        $createdText = ($created == 0) ? null : sprintf(
            $this->translator->trans('You created this training on <strong>%s</strong> at <strong>%s</strong>.'),
            $createdDate->format('d.m.Y'),
            $createdDate->format('H:i')
        );

        $editedDate = new \DateTime();
        $editedDate->setTimestamp($edited);

        $editedText = ($edited == 0) ? null : sprintf(
            $this->translator->trans('Last modification on <strong>%s</strong> at <strong>%s</strong>.'),
            $editedDate->format('d.m.Y'),
            $editedDate->format('H:i')
        );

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
            $secondsPerKilometer = round(new MeterPerSecond()->toBaseUnit($thresholdSpeed));
            $thresholdPace = new PaceFormatter($this->Context->sport()->getSpeedUnit())->format($secondsPerKilometer);
        }

        $lt = $thresholdHeartRate === null && $thresholdPace === null
            ? '-'
            : ($thresholdHeartRate ?? '-') . ' | ' . ($thresholdPace ?? '-');

        return [
            'template' => 'activity/training_view/fitdetails.html.twig',
            'header' => $this->translator->trans('FIT data from the file') . ':',
            'rows' => [
                [
                    'desc' => 'Total ascent (m):',
                    'value' => $activity->fitTotalAscent() != null ? $activity->fitTotalAscent() : '-',
                ],
                [
                    'desc' => 'Total desent (m):',
                    'value' => $activity->fitTotalDescent() != null ? $activity->fitTotalDescent() : '-',
                ],
                [
                    'desc' => $this->getGlossaryLink('VO2MAX avg:', 'vo2max'),
                    'value' => $activity->fitVO2maxEstimate() != null ? $activity->fitVO2maxEstimate() : '-',
                ],
                [
                    'desc' => 'Recovery time (h):',
                    'value' => $activity->fitRecoveryTime() != null ? round($activity->fitRecoveryTime() / 60, 1) : '-',
                ],
                [
                    'desc' => 'New lactate treshhold (bpm | pace):',
                    'value' => $lt,
                ],
                [
                    'desc' => $this->getGlossaryLink('HVR Heart-Rate Variability:', 'hrv'),
                    'value' => $activity->fitHRVscore() != null ? $activity->fitHRVscore() : '-',
                ],
                [
                    'desc' => $this->getGlossaryLink('Performance condition start:', 'performance-condition'),
                    'value' => $activity->fitPerformanceCondition() != null ? sprintf('%+d', $activity->fitPerformanceCondition() - 100) : '-',
                ],
                [
                    'desc' => $this->getGlossaryLink('Performance cond. end:', 'performance-condition'),
                    'value' => $activity->fitPerformanceConditionEnd() != null ? sprintf('%+d', $activity->fitPerformanceConditionEnd() - 100) : '-',
                ],
                [
                    'desc' => 'Max HR (bpm):',
                    'value' => $activity->maxHrUser() != null ? $activity->maxHrUser() : '-',
                ],
                [
                    'desc' => $this->getGlossaryLink($this->translator->trans('Training Effect') . ' benefit:', 'training-effect'),
                    'value' => $activity->fitTrainingEffectBenefit() != null ? runActivity\FitTrainingEffectBenefit::descriptionFromNum($activity->fitTrainingEffectBenefit()) : '-',
                ],
                [
                    'desc' => $this->getGlossaryLink('Aerob training effect:', 'training-effect'),
                    'value' => $activity->fitTrainingEffect() != null ? $activity->fitTrainingEffect() : '-',
                ],
                [
                    'desc' => $this->getGlossaryLink('Anaerob training effect:', 'training-effect'),
                    'value' => $activity->fitAnaerobicTrainingEffect() != null ? $activity->fitAnaerobicTrainingEffect() : '-',
                ],
                [
                    'desc' => 'Creator:',
                    'value' => $activity->creator() != null ? $activity->creator() : '-',
                ],
                [
                    'desc' => 'Creator details:',
                    'value' => $activity->creatorDetails() != null ? $activity->creatorDetails() : '-',
                ],
                [
                    'desc' => 'Avg / max respiration rate (brpm):',
                    'value' => $activity->avgRespirationRate() != null
                                        ? $activity->avgRespirationRate() . ' / ' . $activity->maxRespirationRate() : '- / -',
                ],
                [
                    'desc' => $this->getGlossaryLink('Anstrengung (1-10):', 'self-evaluation'),
                    'value' => $activity->fitSelfEvaluationPerceivedEffort() != null ? $activity->fitSelfEvaluationPerceivedEffort() : '-',
                ],
                [
                    'desc' => $this->getGlossaryLink('Gefühl (1-5):', 'self-evaluation'),
                    'value' => $activity->fitSelfEvaluationFeeling() != null ? runActivity\SelfEvaluationFeeling::descriptionFromNum($activity->fitSelfEvaluationFeeling()) : '-',
                ],
                [
                    'desc' => $this->getGlossaryLink('Trainingsbelastung:', 'training_load_peak'),
                    'value' => $activity->fitLoadPeak() != null ? $activity->fitLoadPeak() : '-',
                ],
                [
                    'desc' => $this->getGlossaryLink('Laufzeit:', 'detection_run_walk'),
                    'value' => $this->getFormattedSeconds($activity->fitRunTime()),
                ],
                [
                    'desc' => $this->getGlossaryLink('Gehzeit:', 'detection_run_walk'),
                    'value' => $this->getFormattedSeconds($activity->fitWalkTime()),
                ],
                [
                    'desc' => $this->getGlossaryLink('Zeit Inaktivität:', 'detection_run_walk'),
                    'value' => $this->getFormattedSeconds($activity->fitStandTime()),
                ],
                [
                    'desc' => 'Sweat loss (ml):',
                    'value' => $activity->fitSweatLoss() != null ? $activity->fitSweatLoss() : '-',
                ],
                [
                    'desc' => $this->translator->trans('Energy') . ' ' . $this->translator->trans('Resting') . ' (kcal):',
                    'value' => $activity->energyInRest() != null ? $activity->energyInRest() : '-',
                ],
            ],
        ];
    }

    protected function getGlossaryLink(string $text, string $glossary): string
    {
        return '<a class="window left" href="glossary/' . $glossary . '"><i class="fa far fa-question-circle"></i></a>&nbsp;' . $text;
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
    protected function addRPE()
    {
        if ($this->Context->activity()->rpe()) {
            $this->BoxedValues[] = new Box\RPE($this->Context, $this->translator);
        }
    }

    /**
     * Add: Cycles #TSC
     */
    protected function addTotalCycles()
    {
        if ($this->Context->activity()->totalCycles()) {
            $box = new Box\TotalCycles($this->Context);
            $box->defineAsFloatingBlock('w50');
            $this->BoxedValues[] = $box;
        }
    }
}
