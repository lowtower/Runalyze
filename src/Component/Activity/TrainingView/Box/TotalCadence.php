<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Box;

use App\Component\Activity\ActivityPresentationContext;
use App\Component\Sport\InternalSport;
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
        if ($Context->sport()->internalSport === InternalSport::Running) {
            $label = $translator->trans('Number of steps');
        } else {
            $label = $translator->trans('Total cadence');
        }

        parent::__construct(
            self::valueOrDash($value),
            '',
            $label
        );
    }
}
