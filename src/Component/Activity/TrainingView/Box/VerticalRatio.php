<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Box;

use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\Value\VerticalRatio as VerticalRatioValue;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for vertical ratio
 *
 * @author Hannes Christiansen
 */
class VerticalRatio extends ValueBox
{
    public function __construct(
        ActivityPresentationContext $Context,
        TranslatorInterface $translator
    ) {
        parent::__construct(
            new VerticalRatioValue($translator, $Context->activity()->verticalRatio() ?? 0)
        );
    }
}
