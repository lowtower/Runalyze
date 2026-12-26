<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityLinker;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\File\AbstractFileExporter;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\File\Types as ExportTypes;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\Share\AbstractSharer;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section\SectionComposite;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section\SectionHeartrate;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section\SectionHRV;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section\SectionLaps;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section\SectionMiscellaneous;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section\SectionOverview;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section\SectionPace;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section\SectionRoute;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section\SectionRouteOnlyElevation;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section\SectionRouteOnlyMap;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section\SectionRunningDynamics;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section\SectionRunScribeData;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section\SectionSwimLane;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section\TrainingViewSection;
use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Markup;

/**
 * Display a training
 *
 * @author Hannes Christiansen
 */
class TrainingView
{
    /**
     * @var list<TrainingViewSection>
     */
    protected array $Sections = [];

    /**
     * @param array{publicUrl: string|null, exporters: list<AbstractSharer>}|null $shareMenu
     */
    public function __construct(
        protected ActivityPresentationContext $Context,
        private readonly TranslatorInterface $translator,
        private readonly ?array $shareMenu = null,
        private readonly ?int $previousActivityId = null,
        private readonly ?int $nextActivityId = null
    ) {
        $this->initSections();
    }

    /**
     * @return array<string, mixed>
     */
    private function toolbar(): array
    {
        $activity = $this->Context->activity();
        $linker = new ActivityLinker($activity, $this->Context->viewSettings()->weekStart());
        $dataview = $this->Context->dataview();

        return [
            'share_menu' => $this->shareMenu,
            'exporters' => $this->fileExporters(),
            'tools' => $this->tools(),
            'activity_id' => $activity->id(),
            'is_public' => $activity->isPublic(),
            'has_race_result' => $this->Context->hasRaceResult(),
            'week_link' => new Markup($linker->weekLink(), 'UTF-8'),
            'date' => $dataview->weekday() . ', ' . $dataview->dateAndDaytime(),
        ];
    }

    /**
     * @return list<AbstractFileExporter>
     */
    private function fileExporters(): array
    {
        $exporters = array_map(
            fn (int $typeId): AbstractFileExporter => ExportTypes::get($typeId, $this->Context, $this->translator),
            array_values(ExportTypes::getEnum())
        );

        return array_values(array_filter($exporters, static fn (AbstractFileExporter $exporter): bool => $exporter->isPossible()));
    }

    /**
     * @return list<string>
     */
    private function tools(): array
    {
        $hasTime = $this->Context->hasTrackdata() && $this->Context->trackdata()
            ->has(TrackSeries::TIME);
        $hasTimeAndDistance = $hasTime && $this->Context->trackdata()
            ->has(TrackSeries::DISTANCE);
        $hasElevations = $this->Context->hasRoute() && $this->Context->route()
            ->hasElevations();

        return array_keys(array_filter([
            'splits' => $hasTimeAndDistance,
            'vo2max' => $this->Context->activity()
                ->vo2maxByHeartRate() > 0,
            'elevation' => $hasElevations,
            'climb_score' => $hasTimeAndDistance && $hasElevations,
            'time_series' => $hasTime,
            'sub_segments' => $hasTimeAndDistance,
        ]));
    }

    protected function initSections(): void
    {
        $activityView = $this->Context->activityPlotSettings();
        $mapFirst = $activityView->showMapFirst();
        $plotMode = $activityView->getPlotMode();

        if ($mapFirst && $plotMode->showCollection()) {
            $this->Sections[] = new SectionComposite($this->Context, $this->translator);
            $this->Sections[] = new SectionLaps($this->Context, $this->translator);
        } else {
            $this->Sections[] = new SectionOverview($this->Context, $this->translator);

            if ($mapFirst) {
                $this->Sections[] = new SectionRouteOnlyMap($this->Context, $this->translator);
            } else {
                $this->Sections[] = new SectionLaps($this->Context, $this->translator);
            }

            $this->Sections[] = new SectionSwimLane($this->Context, $this->translator);

            if ($plotMode->showSeperated()) {
                $this->Sections[] = new SectionHeartrate($this->Context, $this->translator);
                $this->Sections[] = new SectionPace($this->Context, $this->translator);

                if ($mapFirst) {
                    $this->Sections[] = new SectionRouteOnlyElevation($this->Context, $this->translator);
                } else {
                    $this->Sections[] = new SectionRoute($this->Context, $this->translator);
                }
            } else {
                $this->Sections[] = new SectionComposite($this->Context, $this->translator);

                if ($plotMode->showPaceAndHR()) {
                    if ($mapFirst) {
                        $this->Sections[] = new SectionRouteOnlyElevation($this->Context, $this->translator);
                    } else {
                        $this->Sections[] = new SectionRoute($this->Context, $this->translator);
                    }
                } else {
                    if (! $mapFirst) {
                        $this->Sections[] = new SectionRouteOnlyMap($this->Context, $this->translator);
                    }
                }
            }

            if ($mapFirst) {
                $this->Sections[] = new SectionLaps($this->Context, $this->translator);
            }
        }

        if (
            (
                $this->Context->trackdata()
                    ->has(TrackSeries::CADENCE)
                && $this->Context->sport()
                    ->internalSport === InternalSport::Running
            )
            || $this->Context->trackdata()
                ->has(TrackSeries::GROUNDCONTACT)
            || $this->Context->trackdata()
                ->has(TrackSeries::VERTICAL_OSCILLATION)
        ) {
            $this->Sections[] = new SectionRunningDynamics($this->Context, $this->translator);
            $this->Sections[] = new SectionRunScribeData($this->Context, $this->translator);
            $this->Sections[] = new SectionMiscellaneous($this->Context, false, $this->translator);
        } else {
            $this->Sections[] = new SectionRunScribeData($this->Context, $this->translator);
            $this->Sections[] = new SectionMiscellaneous($this->Context, true, $this->translator);
        }

        if ($this->Context->hasHRV()) {
            $this->Sections[] = new SectionHRV($this->Context, $this->translator);
        }
    }

    /**
     * Data for the twig template `activity/training_view.html.twig`
     *
     * @return array<string, mixed>
     */
    public function templateData(): array
    {
        $isShared = $this->Context->isShared();

        return [
            'is_shared' => $isShared,
            'title' => $this->Context->titleWithComment(),
            'toolbar' => $isShared ? null : $this->toolbar(),
            'show_navigation' => ! $isShared || $this->previousActivityId !== null || $this->nextActivityId !== null,
            'previous_activity_id' => $this->previousActivityId,
            'next_activity_id' => $this->nextActivityId,
            'sections' => $this->sectionsTemplateData(),
        ];
    }

    /**
     * Template data of all sections that must be displayed
     *
     * @return array<int, array<string, mixed>>
     */
    private function sectionsTemplateData(): array
    {
        $sections = [];

        foreach ($this->Sections as $Section) {
            $data = $Section->templateData();

            if ($data !== []) {
                $sections[] = $data;
            }
        }

        return $sections;
    }
}
