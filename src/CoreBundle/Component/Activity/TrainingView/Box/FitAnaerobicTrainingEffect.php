<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;

use Runalyze\Activity;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Symfony\Contracts\Translation\TranslatorInterface;

// #TSC: Box class used in the statistic heart-rate page to show the anaerobic value
class FitAnaerobicTrainingEffect extends ValueBox
{
    public function __construct(
        ActivityPresentationContext $Context,
        TranslatorInterface $translator
    ) {
        parent::__construct(
            new Activity\AnaerobicTrainingEffect($Context->activity()->fitAnaerobicTrainingEffect(), $translator),
            '',
            'training-effect' // #TSC: use the same glossary as aerob-training
        );
    }
}
