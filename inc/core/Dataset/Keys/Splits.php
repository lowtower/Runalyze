<?php

/**
 * This file contains class::Splits
 * @package Runalyze
 */

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Duration;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Html\IconRenderer;
use Runalyze\Model\Activity\Splits\Entity;

/**
 * Dataset key: Splits
 *
 * @author Hannes Christiansen
 * @package Runalyze\Dataset\Keys
 */
class Splits extends AbstractKey
{
    /**
     * Enum id
     */
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::SPLITS;
    }

    /**
     * Database key
     */
    public function column(): string
    {
        return 'splits';
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('Splits');
    }

    /**
     * @codeCoverageIgnore
     */
    public function description(): string
    {
        return $this->translator->trans(
            'Splits are shown as clock icon with all lap times as tooltip. '
            . 'They are shown only if there are handmade laps, '
            . 'i.e. there are active and inactive laps, or if it was a race. '
        );
    }

    /**
     * Get string to display this dataset value
     */
    public function stringFor(DatasetContext $context): string
    {
        if (! $context->activity()->splits()->isEmpty()) {
            if (
                $context->activity()
                    ->splits()
                    ->hasActiveAndInactiveLaps()
                || round($context->activity()->splits()->totalDistance()) !== round($context->activity()->distance() ?? 0.0)
            ) {
                $icon = IconRenderer::render('far fa-clock', $this->stringForActiveLaps($context->activity()->splits()));

                if (! $context->isShared() && $context->activity()->id() > 0) {
                    return '<a class="window large" data-size="big" href="activity/' . $context->activity()->id() . '/splits-info">' . $icon . '</a>';
                }

                return $icon;
            }
        }

        return '';
    }

    /**
     * @codeCoverageIgnore
     */
    protected function stringForActiveLaps(Entity $Splits): string
    {
        $laps = [];
        $onlyActiveSplits = $Splits->hasActiveAndInactiveLaps();

        foreach ($Splits->asArray() as $Split) {
            if (! $onlyActiveSplits || $Split->isActive()) {
                $laps[] = Duration::format($Split->time());
            }
        }

        return str_replace('&nbsp;', ' ', implode(' / ', $laps));
    }
}
