<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\SummaryMode;
use Twig\Markup;

final class FitVO2maxEstimate extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['fit_vo2max_estimate'];
    }

    public function label(): string
    {
        return 'VO2max ' . $this->translator->trans('(by file)');
    }

    public function shortLabel(): Markup
    {
        return new Markup('VO<sub>2</sub>max ' . $this->translator->trans('(file)'), 'UTF-8');
    }

    public function description(): string
    {
        return $this->translator->trans("Garmin's newer devices have an integrated VO2max estimation.") . ' '
            . $this->translator->trans('This value refers to your estimated VO2max at the start of the activity.');
    }

    public function contentFor(DatasetContext $context): string
    {
        if ($context->isRunning()) {
            return $context->dataview()
                ->fitVO2maxEstimate();
        }

        return '';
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
