<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\GroundcontactBalance as GroundcontactBalanceValue;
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
            new GroundcontactBalanceValue($translator, $Context->activity()->groundContactBalance() ?? 0)
        );
    }
}
