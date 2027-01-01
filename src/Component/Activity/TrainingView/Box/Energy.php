<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Box;

use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\Value\EnergySource;
use App\Component\Html\IconRenderer;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for energy
 *
 * @author Hannes Christiansen
 * @author Michael Pohl
 */
class Energy extends ValueBox
{
    public function __construct(
        ActivityPresentationContext $Context,
        TranslatorInterface $translator
    ) {
        parent::__construct(
            $Context->dataview()
                ->energy(),
            $Context->activity()
                ->energySource() === EnergySource::Estimated
                ? IconRenderer::render('fa-calculator unimportant atRight', $translator->trans('This value has been estimated.'))
                : '',
            'energy'
        );
    }
}
