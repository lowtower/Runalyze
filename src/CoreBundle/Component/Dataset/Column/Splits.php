<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Activity\Round\RoundCollection;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Duration;
use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\CellTemplate;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Html\IconRenderer;

final class Splits extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['splits'];
    }

    public function label(): string
    {
        return $this->translator->trans('Splits');
    }

    public function description(): string
    {
        return $this->translator->trans(
            'Splits are shown as clock icon with all lap times as tooltip. '
            . 'They are shown only if there are handmade laps, '
            . 'i.e. there are active and inactive laps, or if it was a race. '
        );
    }

    public function contentFor(DatasetContext $context): string|CellTemplate
    {
        if (! $context->activity()->splits()->isEmpty()) {
            if (
                $context->activity()
                    ->splits()
                    ->hasActiveAndInactiveRounds()
                || round($context->activity()->splits()->getTotalDistance()) !== round($context->activity()->distance() ?? 0.0)
            ) {
                $icon = IconRenderer::render('far fa-clock', $this->stringForActiveLaps($context->activity()->splits()));

                if (! $context->isShared() && $context->activity()->id() > 0) {
                    return CellTemplate::windowLink('activity/' . $context->activity()->id() . '/splits-info', $icon, 'large', 'big');
                }

                return $icon;
            }
        }

        return '';
    }

    private function stringForActiveLaps(RoundCollection $Splits): string
    {
        $laps = [];
        $onlyActiveSplits = $Splits->hasActiveAndInactiveRounds();

        foreach ($Splits as $Split) {
            if (! $onlyActiveSplits || $Split->isActive()) {
                $laps[] = Duration::format($Split->getDuration());
            }
        }

        return str_replace("\u{A0}", ' ', implode(' / ', $laps));
    }
}
