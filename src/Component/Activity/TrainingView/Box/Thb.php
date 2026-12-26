<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Box;

use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\Data\TrackSeries;
use App\Component\Activity\Tool\TrackdataAverages;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for Thb
 *
 * @author Michael Pohl
 * @author Hannes Christiansen
 */
class Thb extends AbstractBox
{
    public function __construct(
        ActivityPresentationContext $Context,
        TranslatorInterface $translator,
        int $sensorIndex = 0
    ) {
        if ($sensorIndex === 1) {
            $trackdataKey = TrackSeries::THB_1;
            $label = $translator->trans('THb') . ' (2)';
        } else {
            $trackdataKey = TrackSeries::THB_0;
            $label = $translator->trans('THb');
        }

        $value = new TrackdataAverages($Context->trackdata(), [$trackdataKey]);
        parent::__construct(
            (string) round($value->average($trackdataKey) / 100, 2),
            'g/dL',
            $label
        );
        $this->defineAsFloatingBlock('w50');
    }
}
