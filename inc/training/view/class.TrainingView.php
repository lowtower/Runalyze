<?php

/**
 * This file contains class::TrainingView
 * @package Runalyze\DataObjects\Training\View
 */

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityLinker;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityLinkRenderer;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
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
use Runalyze\Bundle\CoreBundle\Component\Html\TooltipRenderer;
use Runalyze\Export;
use Runalyze\Model;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Display a training
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View
 */
class TrainingView
{
    /**
     * Sections
     * @var TrainingViewSection[]
     */
    protected array $Sections = [];

    private readonly TranslatorInterface $translator;

    /**
     * @param list<string> $ToolbarLinks
     */
    public function __construct(
        protected ActivityPresentationContext $Context,
        protected array $ToolbarLinks = [],
        private readonly ?int $previousActivityId = null,
        private readonly ?int $nextActivityId = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        $this->initToolbarLinks();
        $this->initSections();
    }

    private function initToolbarLinks(): void
    {
        if ($this->Context->isShared()) {
            return;
        }

        $Linker = new ActivityLinker($this->Context->activity(), $this->translator, $this->Context->viewSettings()->weekStart());
        $this->initExportLinks();
        $this->initToolsLinks();
        $this->initEditLinks($Linker);

        $this->ToolbarLinks[] = TooltipRenderer::wrap($Linker->weekLink(), '<em>' . $this->translator->trans('Show week') . '</em><br>' . $this->Context->dataview()->weekday() . ', ' . $this->Context->dataview()->dateAndDaytime());
    }

    /**
     * Init download links
     */
    protected function initExportLinks()
    {
        $this->ToolbarLinks[] = '<li class="with-submenu"><span class="link"><i class="fa fa-fw fa-download"></i> ' . $this->translator->trans('Export') . '</span><ul class="submenu">';

        foreach (Export\File\Types::getEnum() as $typeid) {
            $Exporter = Export\File\Types::get($typeid, $this->Context, $this->translator);

            if ($Exporter->isPossible()) {
                $this->ToolbarLinks[] = '<li><a href="' . $Exporter->url() . '"><i class="fa fa-fw ' . $Exporter->iconClass() . '"></i> ' . sprintf($this->translator->trans('as %s'), strtoupper($Exporter->extension())) . '</a></li>';
            }
        }

        $this->ToolbarLinks[] = '</ul></li>';
    }

    protected function initToolsLinks()
    {
        $toolsLinks = [];

        if (
            $this->Context->hasTrackdata()
            && $this->Context->trackdata()
                ->has(Model\Trackdata\Entity::DISTANCE)
            && $this->Context->trackdata()
                ->has(Model\Trackdata\Entity::TIME)
        ) {
            $toolsLinks[] = '<li><a class="window link" data-size="big" href="activity/' . $this->Context->activity()->id() . '/splits-info"><i class="fa far fa-fw fa-chart-bar"></i> ' . $this->translator->trans('Analyze splits') . '</a></li>';
        }

        if ($this->Context->activity()->vo2maxByHeartRate() > 0) {
            $toolsLinks[] = '<li><a class="window link" data-size="small" href="activity/' . $this->Context->activity()->id() . '/vo2max-info"><i class="fa fa-fw fa-calculator"></i> ' . $this->translator->trans('Show VO<sub>2</sub>max calculation') . '</a></li>';
        }

        if ($this->Context->hasRoute() && $this->Context->route()->hasElevations()) {
            $toolsLinks[] = '<li><a class="window link" data-size="normal" href="activity/' . $this->Context->activity()->id() . '/elevation-info"><i class="fa far fa-fw fa-chart-area"></i> ' . $this->translator->trans('More about elevation') . '</a></li>';
        }

        if ($this->Context->hasTrackdata() && $this->Context->trackdata()->has(Model\Trackdata\Entity::TIME) && $this->Context->trackdata()->has(Model\Trackdata\Entity::DISTANCE) && $this->Context->hasRoute() && $this->Context->route()->hasElevations()) {
            $toolsLinks[] = '<li><a class="window link" data-size="normal" href="activity/' . $this->Context->activity()->id() . '/climb-score"><i class="fa far fa-fw fa-chart-area"></i> ' . $this->translator->trans('Climb score') . '</a></li>';
        }

        if ($this->Context->hasTrackdata() && $this->Context->trackdata()->has(Model\Trackdata\Entity::TIME)) {
            $toolsLinks[] = '<li><a class="window link" data-size="big" href="activity/' . $this->Context->activity()->id() . '/time-series-info"><i class="fa far fa-fw fa-chart-line"></i> ' . $this->translator->trans('Analyze time series') . '</a></li>';
        }

        if ($this->Context->hasTrackdata() && $this->Context->trackdata()->has(Model\Trackdata\Entity::TIME) && $this->Context->trackdata()->has(Model\Trackdata\Entity::DISTANCE)) {
            $toolsLinks[] = '<li><a class="window link" data-size="big" href="activity/' . $this->Context->activity()->id() . '/sub-segments-info"><i class="fa far fa-fw fa-chart-bar"></i> ' . $this->translator->trans('Find best sub segments') . '</a></li>';
        }

        if ($toolsLinks !== []) {
            $this->ToolbarLinks = array_merge(
                $this->ToolbarLinks,
                ['<li class="with-submenu"><span class="link"><i class="fa fa-fw fa-magic"></i> ' . $this->translator->trans('Tools') . '</span><ul class="submenu">'],
                $toolsLinks,
                ['</ul></li>']
            );
        }
    }

    protected function initEditLinks(ActivityLinker $linker): void
    {
        if ($this->Context->activity()->isPublic()) {
            $privacyLabel = $this->translator->trans('Make private');
            $privacyIcon = 'fa-lock';
        } else {
            $privacyLabel = $this->translator->trans('Make public');
            $privacyIcon = 'fa-unlock';
        }

        if ($this->Context->hasRaceResult()) {
            $raceResultLabel = $this->translator->trans('Edit race result');
        } else {
            $raceResultLabel = $this->translator->trans('Add race result');
        }

        $this->ToolbarLinks[] = '<li class="with-submenu"><span class="link"><i class="fa fa-fw fa-wrench"></i></span><ul class="submenu">';
        $this->ToolbarLinks[] = '<li><a data-size="small" class="window link" href="' . $linker->editUrl() . '">' . Icon::$EDIT . ' ' . $this->translator->trans('Edit activity') . '</a></li>';
        $this->ToolbarLinks[] = '<li><a class="window link" href="my/raceresult/' . $this->Context->activity()->id() . '"><i class="fa fa-fw fa-trophy"></i> ' . $raceResultLabel . '</a></li>';
        $this->ToolbarLinks[] = '<li><button type="button" class="link" data-runalyze-activity-action="privacy" data-activityid="' . $this->Context->activity()->id() . '"><i class="fa fa-fw ' . $privacyIcon . '"></i> ' . $privacyLabel . '</button></li>';
        $this->ToolbarLinks[] = '<li><button type="button" class="link" data-runalyze-activity-action="delete" data-activityid="' . $this->Context->activity()->id() . '" data-confirm="' . htmlspecialchars($this->translator->trans('Do you really want to delete this activity?'), ENT_QUOTES) . '"><i class="fa fa-fw fa-trash"></i> ' . $this->translator->trans('Delete activity') . '</button></li>';
        $this->ToolbarLinks[] = '</ul></li>';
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
                    ->has(\Runalyze\Model\Trackdata\Entity::CADENCE)
                && $this->Context->sport()
                    ->getInternalProfileEnum() === \Runalyze\Profile\Sport\SportProfile::RUNNING
            )
            || $this->Context->trackdata()
                ->has(\Runalyze\Model\Trackdata\Entity::GROUNDCONTACT)
            || $this->Context->trackdata()
                ->has(\Runalyze\Model\Trackdata\Entity::VERTICAL_OSCILLATION)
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
     * The sections are still built by the legacy section classes and are
     * passed as structured template data. Their content (boxed values,
     * tables, plots) will be ported to twig templates step by step.
     *
     * @return array<string, mixed>
     */
    public function templateData(): array
    {
        $isShared = $this->Context->isShared();

        return [
            'is_shared' => $isShared,
            'title' => $this->Context->titleWithComment(),
            'toolbar_links' => $this->ToolbarLinks,
            'navigation_prev' => $isShared ? '' : $this->navigationLink($this->previousActivityId, 'left'),
            'navigation_next' => $isShared ? '' : $this->navigationLink($this->nextActivityId, 'right'),
            'refresh_icon' => Icon::$REFRESH_SMALL,
            'sections' => $this->sectionsTemplateData(),
        ];
    }

    /**
     * Link to the previous/next activity or a transparent icon if there is none
     */
    private function navigationLink(?int $id, string $direction): string
    {
        if ($id !== null) {
            return ActivityLinkRenderer::link($id, '<i class="fa fa-fw fa-chevron-' . $direction . '"></i>');
        }

        return '<i class="transparent-70 fa-grey fa fa-fw fa-chevron-' . $direction . '"></i>';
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
