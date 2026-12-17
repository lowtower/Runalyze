<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Symfony\Contracts\Translation\TranslatorInterface;

class FlightRatio extends AbstractBox
{
    public function __construct(
        ActivityPresentationContext $context,
        TranslatorInterface $translator
    ) {
        $flightRatio = $context->activity()
            ->flightRatio();

        parent::__construct(
            $flightRatio !== null ? number_format(100 * $flightRatio, 1) : '-',
            '&#37;',
            $translator->trans('Flight ratio')
        );
    }
}
