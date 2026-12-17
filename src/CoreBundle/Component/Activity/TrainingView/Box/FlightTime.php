<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;

use Helper;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Symfony\Contracts\Translation\TranslatorInterface;

class FlightTime extends AbstractBox
{
    public function __construct(
        ActivityPresentationContext $context,
        TranslatorInterface $translator
    ) {
        $flightTime = $context->activity()->flightTime();
        parent::__construct(
            $flightTime !== null ? Helper::Unknown(round($flightTime), '-') : '-',
            'ms',
            $translator->trans('Flight time')
        );
    }
}
