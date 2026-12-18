<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\TrainingEffect;
use Symfony\Contracts\Translation\TranslatorInterface;

class FitTrainingEffect extends ValueBox
{
    public function __construct(
        ActivityPresentationContext $Context,
        TranslatorInterface $translator
    ) {
        parent::__construct(
            new TrainingEffect($translator, $Context->activity()->fitTrainingEffect()),
            '',
            'training-effect'
        );
    }
}
