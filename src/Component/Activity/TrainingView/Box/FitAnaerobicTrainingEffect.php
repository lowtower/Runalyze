<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Box;

use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\Value\AnaerobicTrainingEffect;
use Symfony\Contracts\Translation\TranslatorInterface;

// #TSC: Box class used in the statistic heart-rate page to show the anaerobic value
class FitAnaerobicTrainingEffect extends ValueBox
{
    public function __construct(
        ActivityPresentationContext $Context,
        TranslatorInterface $translator
    ) {
        parent::__construct(
            new AnaerobicTrainingEffect($translator, $Context->activity()->fitAnaerobicTrainingEffect()),
            '',
            'training-effect' // #TSC: use the same glossary as aerob-training
        );
    }
}
