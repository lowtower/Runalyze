<?php

/**
 * This file contains class::TrainingView
 * @package Runalyze\DataObjects\Training\View
 */

use Runalyze\Configuration;
use Runalyze\Export;
use Runalyze\Model;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity\Linker;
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
        protected \Runalyze\View\Activity\Context $Context,
        protected array $ToolbarLinks = [],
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

        $Linker = new Linker($this->Context->activity(), $this->translator);
        $this->initExportLinks();
        $this->initToolsLinks();
        $this->initEditLinks($Linker);

        $this->ToolbarLinks[] = Ajax::tooltip($Linker->weekLink(), '<em>' . $this->translator->trans('Show week') . '</em><br>' . $this->Context->dataview()->weekday() . ', ' . $this->Context->dataview()->dateAndDaytime());
    }

    /**
     * Init download links
     */
    protected function initExportLinks()
    {
        $this->ToolbarLinks[] = '<li class="with-submenu"><span class="link"><i class="fa fa-fw fa-download"></i> ' . $this->translator->trans('Export') . '</span><ul class="submenu">';

        foreach (Export\File\Types::getEnum() as $typeid) {
            $Exporter = Export\File\Types::get($typeid, $this->Context);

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

    protected function initEditLinks(Linker $linker)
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
        $this->ToolbarLinks[] = '<li>' . Ajax::window('<a class="link" href="' . $linker->editUrl() . '">' . Icon::$EDIT . ' ' . $this->translator->trans('Edit activity') . '</a> ', 'small') . '</li>';
        $this->ToolbarLinks[] = '<li>' . Ajax::window('<a class="link" href="my/raceresult/' . $this->Context->activity()->id() . '"><i class="fa fa-fw fa-trophy"></i> ' . $raceResultLabel . '</a></li></a> ', 'normal') . '</li>';
        $this->ToolbarLinks[] = '<li><a class="ajax" target="statistics-inner" href="activity/' . $this->Context->activity()->id() . '?action=changePrivacy"><i class="fa fa-fw ' . $privacyIcon . '"></i> ' . $privacyLabel . '</a></li>';
        $this->ToolbarLinks[] = '<li><a class="ajax" target="statistics-inner" href="activity/' . $this->Context->activity()->id() . '/delete" data-confirm="' . $this->translator->trans('Do you really want to delete this activity?') . '"><i class="fa fa-fw fa-trash"></i> ' . $this->translator->trans('Delete activity') . '</a></li>';
        $this->ToolbarLinks[] = '</ul></li>';
    }

    protected function initSections()
    {
        if (Configuration::ActivityView($this->translator)->mapFirst() && Configuration::ActivityView($this->translator)->plotMode()->showCollection()) {
            $this->Sections[] = new SectionComposite($this->Context, $this->translator);
            $this->Sections[] = new SectionLaps($this->Context, $this->translator);
        } else {
            $this->Sections[] = new SectionOverview($this->Context, $this->translator);

            if (Configuration::ActivityView($this->translator)->mapFirst()) {
                $this->Sections[] = new SectionRouteOnlyMap($this->Context, $this->translator);
            } else {
                $this->Sections[] = new SectionLaps($this->Context, $this->translator);
            }

            $this->Sections[] = new SectionSwimLane($this->Context, $this->translator);

            if (Configuration::ActivityView($this->translator)->plotMode()->showSeperated()) {
                $this->Sections[] = new SectionHeartrate($this->Context, $this->translator);
                $this->Sections[] = new SectionPace($this->Context, $this->translator);

                if (Configuration::ActivityView($this->translator)->mapFirst()) {
                    $this->Sections[] = new SectionRouteOnlyElevation($this->Context, $this->translator);
                } else {
                    $this->Sections[] = new SectionRoute($this->Context, $this->translator);
                }
            } else {
                $this->Sections[] = new SectionComposite($this->Context, $this->translator);

                if (Configuration::ActivityView($this->translator)->plotMode()->showPaceAndHR()) {
                    if (Configuration::ActivityView($this->translator)->mapFirst()) {
                        $this->Sections[] = new SectionRouteOnlyElevation($this->Context, $this->translator);
                    } else {
                        $this->Sections[] = new SectionRoute($this->Context, $this->translator);
                    }
                } else {
                    if (! Configuration::ActivityView($this->translator)->mapFirst()) {
                        $this->Sections[] = new SectionRouteOnlyMap($this->Context, $this->translator);
                    }
                }
            }

            if (Configuration::ActivityView($this->translator)->mapFirst()) {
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
            'title' => $this->Context->dataview()->titleWithComment(),
            'toolbar_links' => $this->ToolbarLinks,
            'navigation_prev' => $isShared ? '' : $this->navigationLink(Linker::prevId($this->Context->activity()->id(), $this->Context->activity()->timestamp()), 'left'),
            'navigation_next' => $isShared ? '' : $this->navigationLink(Linker::nextId($this->Context->activity()->id(), $this->Context->activity()->timestamp()), 'right'),
            'refresh_icon' => Icon::$REFRESH_SMALL,
            'sections' => $this->sectionsTemplateData(),
            'plots_js' => Ajax::wrapJSforDocumentReady('RunalyzePlot.resizeTrainingCharts();'),
        ];
    }

    /**
     * Link to the previous/next activity or a transparent icon if there is none
     *
     * @param bool|int $id id of the neighbouring activity or false
     */
    private function navigationLink(bool|int $id, string $direction): string
    {
        if ($id !== false) {
            return Ajax::trainingLink($id, '<i class="fa fa-fw fa-chevron-' . $direction . '"></i>');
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
