<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;

use Runalyze\Activity;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for ground contact balance
 *
 * @author Hannes Christiansen
 * @author Michael Pohl
 */
class GroundContactBalance extends ValueBox
{
    public function __construct(
        ActivityPresentationContext $Context,
        TranslatorInterface $translator
    ) {
        parent::__construct(
            new Activity\GroundcontactBalance($Context->activity()->groundContactBalance() ?? 0, $translator)
        );
    }
}
