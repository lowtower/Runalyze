<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Box;

use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\Value\TrainingEffect;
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
