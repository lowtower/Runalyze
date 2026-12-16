<?php

/**
 * This file contains class::SectionRouteRowElevation
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\TerrainChartFactory;
use Runalyze\Configuration;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity\Box;
use Runalyze\View\Activity\Linker;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Row: Route
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionRouteRowElevation extends TrainingViewSectionRow
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?ActivityPresentationContext $Context = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($Context, $translator);
    }

    protected function setPlot()
    {
        $this->Plot = new TerrainChartFactory($this->translator)->create(
            $this->Context,
            $this->Context->configuration()?->getGeneral()->getDistanceUnitSystem() ?? Configuration::General($this->translator)->distanceUnitSystem(),
            $this->Context->configuration()?->getActivityView()->shouldSmoothCurves() ?? Configuration::ActivityView($this->translator)->smoothCurves()
        );
    }

    protected function setContent()
    {
        $this->addElevation();
        $this->addClimbScore();

        foreach ($this->BoxedValues as &$Value) {
            $Value->defineAsFloatingBlock('w50');
        }

        if ($this->Context->hasRoute()) {
            $this->addCourse();

            if ($this->Context->route()->hasElevations()) {
                $this->addInfoLink();
            }
        }
    }

    /**
     * Add: elevation
     */
    protected function addElevation()
    {
        if ($this->Context->activity()->distance() > 0 || $this->Context->activity()->elevation() > 0) {
            if ($this->Context->activity()->distance() > 0) {
                $this->BoxedValues[] = new Box\Distance($this->Context, $this->translator);
            }

            $this->BoxedValues[] = new Box\Elevation($this->Context);

            // TODO: Calculated elevation?

            if ($this->Context->activity()->elevation() > 0) {
                if ($this->Context->activity()->distance() > 0) {
                    $this->BoxedValues[] = new Box\Gradient($this->Context, $this->translator);
                }

                $this->BoxedValues[] = new Box\ElevationUpDown($this->Context, $this->translator);
            }
        }
    }

    protected function addClimbScore()
    {
        if ($this->Context->activity()->climbScore() !== null) {
            $this->BoxedValues[] = new BoxedValue(
                number_format($this->Context->activity()->climbScore(), 1),
                '',
                $this->translator->trans('Climb Score')
            );

            $this->BoxedValues[] = new BoxedValue(
                (string) round(100 * $this->Context->activity()->percentageHilly()),
                '&#37;',
                $this->translator->trans('Percentage hilly')
            );
        }
    }

    /**
     * Add: course
     */
    protected function addCourse()
    {
        if ($this->Context->route()->name() !== '') {
            $PathBox = new BoxedValue($this->Context->route()->name(), '', $this->translator->trans('Course'));
            $PathBox->defineAsFloatingBlock('w100 flexible-height');

            $this->BoxedValues[] = $PathBox;
        }
    }

    protected function addInfoLink()
    {
        $this->Footer = '';

        $Linker = new Linker($this->Context->activity(), $this->translator);

        if ($this->Context->activity()->climbScore() !== null) {
            $this->Footer .= HTML::info('<a class="window" href="' . $Linker->urlToClimbScore() . '">' . $this->translator->trans('Climb Score view') . '</a>');
        }

        if (! $this->Context->isShared()) {
            $this->Footer .= HTML::info('<a class="window" href="' . $Linker->urlToElevationInfo() . '">' . $this->translator->trans('More about elevation') . '</a>');
        }

        if ($this->Context->route()->hasCorrectedElevations()) {
            $this->Footer .= HTML::info($this->translator->trans('Elevation data were corrected.'));
        } elseif ($this->Context->route()->hasOriginalElevations() && ($this->Context->configuration()?->getActivityForm()->isAutomaticElevationCorrectionActivated() ?? Configuration::ActivityForm($this->translator)->correctElevation())) {
            $this->Footer .= HTML::warning($this->translator->trans('Elevation data are not corrected.'));
        }

        // TODO: Add link to correct them now!
    }
}
