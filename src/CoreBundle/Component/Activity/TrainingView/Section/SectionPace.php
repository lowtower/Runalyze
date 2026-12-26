<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section;

use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;

/**
 * Section: Pace
 *
 * @author Hannes Christiansen
 */
class SectionPace extends TrainingViewSectionTabbedPlot
{
    protected function setHeaderAndRows(): void
    {
        $this->Header = $this->translator->trans('Pace data');

        $this->appendRowTabbedPlot(new SectionPaceRow($this->Context, $this->translator));
    }

    /**
     * Has the training all required data?
     */
    protected function hasRequiredData(): bool
    {
        return ($this->Context->activity()->distance() > 0 && $this->Context->activity()->duration() > 0) || $this->Context->trackdata()
            ->has(TrackSeries::PACE);
    }

    /**
     * CSS-ID
     */
    protected function cssId(): string
    {
        return 'pace';
    }
}
