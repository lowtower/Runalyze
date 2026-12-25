<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\PaceFormatter;
use Runalyze\Calculation\Activity\GradeAdjustedPaceCalculator;
use Runalyze\Model\Trackdata\Entity as Trackdata;
use Runalyze\Profile\Sport\SportProfile;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for the grade adjusted pace (=GAP)
 *
 * @author codeproducer
 */
class GradeAdjustedPace extends AbstractBox
{
    public function __construct(
        ActivityPresentationContext $context,
        TranslatorInterface $translator
    ) {
        $formatter = new PaceFormatter($context->sport()->getSpeedUnit());
        $adjustedTime = new GradeAdjustedPaceCalculator($context)->getAdjustedTime();
        $pace = PaceFormatter::secondsPerKilometer($adjustedTime, $context->activity()->distance() ?? 0.0);

        parent::__construct(
            $formatter->value($pace),
            $formatter->appendix(),
            $translator->trans('avg.') . ' ' . ($formatter->isTimeFormat() ? 'GAP' : 'GAP Speed')
        );
    }

    public static function hasPace(ActivityPresentationContext $context): bool
    {
        return $context->sport()
            ->getInternalProfileEnum() === SportProfile::RUNNING
            && $context->hasRoute() && $context->route()
                ->hasElevations()
            && $context->hasTrackdata()
            && $context->trackdata()
                ->has(Trackdata::DISTANCE)
            && $context->trackdata()
                ->has(Trackdata::TIME)
            && $context->trackdata()
                ->num() === $context->route()
                ->num();
    }
}
