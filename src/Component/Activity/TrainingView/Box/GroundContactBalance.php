<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Box;

use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\Value\GroundcontactBalance as GroundcontactBalanceValue;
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
