<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityLinker;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box\BoxedValue;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\TerrainChartFactory;
use Runalyze\Bundle\CoreBundle\Component\Html\MessageRenderer;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Row: Route
 *
 * @author Hannes Christiansen
 */
class SectionRouteRowElevation extends TrainingViewSectionRow
{
    public function __construct(
        ActivityPresentationContext $Context,
        private readonly TranslatorInterface $translator
    ) {
        parent::__construct($Context);
    }

    protected function setPlot(): void
    {
        $this->Plot = new TerrainChartFactory($this->translator)->create(
            $this->Context,
            $this->Context->viewSettings()->distanceUnitSystem(),
            $this->Context->activityPlotSettings()->shouldSmoothCurves()
        );
    }

    protected function setContent(): void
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
    protected function addElevation(): void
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

    protected function addClimbScore(): void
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
    protected function addCourse(): void
    {
        $routeName = $this->Context->visibleRouteName();

        if ($routeName !== '') {
            $PathBox = new BoxedValue(htmlspecialchars($routeName), '', $this->translator->trans('Course'));
            $PathBox->defineAsFloatingBlock('w100 flexible-height');

            $this->BoxedValues[] = $PathBox;
        }
    }

    protected function addInfoLink(): void
    {
        $this->Footer = '';

        $Linker = new ActivityLinker($this->Context->activity());

        if ($this->Context->activity()->climbScore() !== null) {
            $this->Footer .= MessageRenderer::info('<a class="window" href="' . $Linker->urlToClimbScore() . '">' . $this->translator->trans('Climb Score view') . '</a>');
        }

        if (! $this->Context->isShared()) {
            $this->Footer .= MessageRenderer::info('<a class="window" href="' . $Linker->urlToElevationInfo() . '">' . $this->translator->trans('More about elevation') . '</a>');
        }

        if ($this->Context->route()->hasCorrectedElevations()) {
            $this->Footer .= MessageRenderer::info($this->translator->trans('Elevation data were corrected.'));
        } elseif ($this->Context->route()->hasOriginalElevations() && $this->Context->isAutomaticElevationCorrectionActivated()) {
            $this->Footer .= MessageRenderer::warning($this->translator->trans('Elevation data are not corrected.'));
        }

        // TODO: Add link to correct them now!
    }
}
