<?php

declare(strict_types=1);

namespace Runalyze\View\Activity\Box;

use Runalyze\Activity;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity\Context;
use Symfony\Contracts\Translation\TranslatorInterface;

class FitTrainingEffect extends ValueBox
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        Context $Context,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct(
            new Activity\TrainingEffect($Context->activity()->fitTrainingEffect(), $this->translator),
            '',
            'training-effect'
        );
    }
}
