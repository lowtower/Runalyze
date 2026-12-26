<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Box;

use App\Component\Activity\ActivityPresentationContext;
use Symfony\Contracts\Translation\TranslatorInterface;

class FlightTime extends AbstractBox
{
    public function __construct(
        ActivityPresentationContext $context,
        TranslatorInterface $translator
    ) {
        $flightTime = $context->activity()->flightTime();
        parent::__construct(
            $flightTime !== null ? self::valueOrDash(round($flightTime)) : '-',
            'ms',
            $translator->trans('Flight time')
        );
    }
}
