<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section;

class SectionRunScribeData extends TrainingViewSectionTabbedPlot
{
    protected function setHeaderAndRows(): void
    {
        $this->Header = 'RunScribe';
        $this->HelpUrl = 'https://runscribe.com/metrics/';

        $this->appendRowTabbedPlot(new SectionRunScribeDataRow($this->Context, $this->translator));
    }

    protected function hasRequiredData(): bool
    {
        return $this->Context->hasTrackdata() && $this->Context->trackdata()
            ->hasRunScribeData();
    }

    protected function cssId(): string
    {
        return 'runscribe';
    }
}
