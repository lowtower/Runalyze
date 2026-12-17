<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\PaceFormatter;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for pace
 *
 * @author Hannes Christiansen
 */
class Pace extends AbstractBox
{
    public function __construct(
        ActivityPresentationContext $Context,
        TranslatorInterface $translator
    ) {
        $formatter = new PaceFormatter($Context->sport()->getSpeedUnit());

        parent::__construct(
            $formatter->value($Context->dataview()->paceInSecondsPerKilometer()),
            $formatter->appendix(),
            $translator->trans('avg.') . ' ' . ($formatter->isTimeFormat() ? $translator->trans('Pace') : $translator->trans('Speed'))
        );
    }
}
