<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;

use Helper;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Profile\Sport\SportProfile;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for total cadence
 *
 * @author Hannes Christiansen
 */
class TotalCadence extends AbstractBox
{
    public function __construct(
        ActivityPresentationContext $Context,
        TranslatorInterface $translator
    ) {
        $TotalCadence = $Context->dataview()
            ->cadence();
        $value = round($TotalCadence->value() * ($Context->activity()->duration() / 60));
        if ($Context->sport()->getInternalProfileEnum() === SportProfile::RUNNING) {
            $label = $translator->trans('Number of steps');
        } else {
            $label = $translator->trans('Total cadence');
        }

        parent::__construct(
            Helper::Unknown($value, '-'),
            '',
            $label
        );
    }
}
