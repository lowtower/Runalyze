<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Box;

use App\Bridge\Activity\Calculation\GradeAdjustedTimeCalculator;
use App\Bridge\Activity\Calculation\GradientCalculator;
use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\Data\TrackSeries;
use App\Component\Activity\PaceFormatter;
use App\Component\Sport\InternalSport;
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
        $formatter = new PaceFormatter($context->sport()->paceUnit);
        $trackdata = $context->trackdata();
        $gradients = new GradientCalculator()->calculate($context->route()->elevations(), $trackdata->distance());
        $adjustedTime = new GradeAdjustedTimeCalculator()->calculate($trackdata->time(), $gradients);
        $pace = PaceFormatter::secondsPerKilometer($adjustedTime, $context->activity()->distance() ?? 0.0);

        parent::__construct(
            $formatter->value($pace),
            $formatter->appendix(),
            $translator->trans('avg.') . ' ' . ($formatter->isTimeFormat() ? 'GAP' : $translator->trans('GAP Speed')),
            '',
            'grade-adjusted-pace'
        );
    }

    public static function hasPace(ActivityPresentationContext $context): bool
    {
        return $context->sport()
            ->internalSport === InternalSport::Running
            && $context->hasRoute() && $context->route()
                ->hasElevations()
            && $context->hasTrackdata()
            && $context->trackdata()
                ->has(TrackSeries::DISTANCE)
            && $context->trackdata()
                ->has(TrackSeries::TIME)
            && $context->trackdata()
                ->num() === $context->route()
                ->num();
    }
}
