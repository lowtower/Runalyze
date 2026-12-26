<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\SummaryMode;
use Twig\Markup;

final class FitHrvAnalysis extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['fit_hrv_analysis'];
    }

    public function label(): string
    {
        return $this->translator->trans('HRV score') . ' ' . $this->translator->trans('(by file)');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('HRV');
    }

    public function description(): string
    {
        return $this->translator->trans(
            'Garmin calculates some HRV score within the first 12 minutes of '
            . 'every activity. The value - probably the recovery time in minutes - '
            . 'is display as a colored marker, green for low values and red for high values. '
            . 'Garmin shows this value as recovery status.'
        );
    }

    public function contentFor(DatasetContext $context): Markup
    {
        return new Markup($context->dataview()->fitHRVscore(), 'UTF-8');
    }

    public function summaryMode(): SummaryMode
    {
        return SummaryMode::Average;
    }

    public function cssClass(): string
    {
        return 'small';
    }
}
