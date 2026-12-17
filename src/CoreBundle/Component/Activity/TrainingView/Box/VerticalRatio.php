<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;

use Runalyze\Activity;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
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
            new Activity\VerticalRatio($Context->activity()->verticalRatio() ?? 0, $translator)
        );
    }
}
