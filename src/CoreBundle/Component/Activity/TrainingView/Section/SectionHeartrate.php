<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section;

/**
 * Section: Heartrate
 *
 * @author Hannes Christiansen
 */
class SectionHeartrate extends TrainingViewSectionTabbedPlot
{
    protected function setHeaderAndRows(): void
    {
        $this->Header = $this->translator->trans('Heartrate data');

        $this->appendRowTabbedPlot(new SectionHeartrateRow($this->Context, $this->translator));
    }

    /**
     * Has the training all required data?
     */
    protected function hasRequiredData(): bool
    {
        return $this->Context->activity()
            ->hrAvg() > 0;
    }

    /**
     * CSS-ID
     */
    protected function cssId(): string
    {
        return 'heartrate';
    }
}
