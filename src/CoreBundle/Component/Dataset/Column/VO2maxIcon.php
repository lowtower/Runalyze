<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Activity\VO2maxTrend;
use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\CellTemplate;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\SummaryMode;
use Twig\Markup;

final class VO2maxIcon extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['vo2max', 'vo2max_with_elevation'];
    }

    public function label(): string
    {
        return $this->translator->trans('Effective VO2max icon');
    }

    public function shortLabel(): Markup
    {
        return new Markup('VO<sub>2</sub>max', 'UTF-8');
    }

    public function description(): string
    {
        return $this->translator->trans(
            'Each VO<sub>2</sub>max value of an activity is marked with an arrow '
                . 'to show if the value is (much) higher than your current shape, '
                . 'equal to it or (much) lower:'
        ) . ' '
            . implode('', array_map(static fn (VO2maxTrend $trend): string => $trend->icon(), VO2maxTrend::cases()));
    }

    public function contentFor(DatasetContext $context): string|Markup|CellTemplate
    {
        if ($context->isRunning() && $context->dataview()->usedVO2maxValue() > 0) {
            $icon = new Markup($context->dataview()->effectiveVO2maxIcon(), 'UTF-8');

            if (! $context->isShared() && $context->activity()->id() > 0) {
                return CellTemplate::windowLink('activity/' . $context->activity()->id() . '/vo2max-info', $icon);
            }

            return $icon;
        }

        return '';
    }

    public function summaryMode(): SummaryMode
    {
        return SummaryMode::VO2max;
    }
}
