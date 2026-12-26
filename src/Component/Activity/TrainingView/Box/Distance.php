<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Box;

use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\Value\Distance as ActivityDistance;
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
            new ActivityDistance($translator, $Context->activity()->distance(), $Context->viewSettings()->distanceUnitSystem())
        );
    }
}
