<?php

declare(strict_types=1);

namespace Runalyze\View\Activity\Box;

use Runalyze\Activity;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

// #TSC: Box class used in the statistic heart-rate page to show the anaerobic value
class FitAnaerobicTrainingEffect extends ValueBox
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ActivityPresentationContext $Context,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct(
            new Activity\AnaerobicTrainingEffect($Context->activity()->fitAnaerobicTrainingEffect(), $this->translator),
            '',
            'training-effect' // #TSC: use the same glossary as aerob-training
        );
    }
}
