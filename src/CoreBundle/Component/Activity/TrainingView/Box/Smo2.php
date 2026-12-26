<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Tool\TrackdataAverages;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for Smo2
 *
 * @author Michael Pohl
 * @author Hannes Christiansen
 */
class Smo2 extends AbstractBox
{
    public function __construct(
        ActivityPresentationContext $Context,
        TranslatorInterface $translator,
        int $sensorIndex = 0
    ) {
        if ($sensorIndex === 1) {
            $trackdataKey = TrackSeries::SMO2_1;
            $label = $translator->trans('SmO2') . ' (2)';
        } else {
            $trackdataKey = TrackSeries::SMO2_0;
            $label = $translator->trans('SmO2');
        }

        $average = new TrackdataAverages($Context->trackdata(), [$trackdataKey])->average($trackdataKey);
        parent::__construct(
            $average === null ? '-' : (string) round($average, 2),
            '%',
            $label
        );
        $this->defineAsFloatingBlock('w50');
    }
}
