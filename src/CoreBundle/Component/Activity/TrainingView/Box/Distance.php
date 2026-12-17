<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;

use Runalyze\Activity;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for distance
 *
 * @author Hannes Christiansen
 */
class Distance extends ValueBox
{
    public function __construct(
        ActivityPresentationContext $Context,
        TranslatorInterface $translator
    ) {
        parent::__construct(
            new Activity\Distance($Context->activity()->distance(), $Context->viewSettings()->distanceUnitSystem(), $translator)
        );
    }
}
