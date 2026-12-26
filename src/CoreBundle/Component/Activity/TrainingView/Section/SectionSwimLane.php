<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section;

use Runalyze\Bundle\CoreBundle\Component\Activity\Data\SwimSeries;

/**
 * Section: Swim Lane
 *
 * @author Hannes Christiansen
 */
class SectionSwimLane extends TrainingViewSectionTabbedPlot
{
    protected function setHeaderAndRows(): void
    {
        $this->appendRowTabbedPlot(new SectionSwimLaneRow($this->Context, $this->translator));
        $this->Header = $this->translator->trans('Lanes');
    }

    /**
     * Has the training all required data?
     */
    protected function hasRequiredData(): bool
    {
        return $this->Context->swimdata()
            ->has(SwimSeries::STROKE);
    }

    /**
     * CSS-ID
     */
    protected function cssId(): string
    {
        return 'swim-laps';
    }
}
