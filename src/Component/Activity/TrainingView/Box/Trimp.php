<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Box;

use App\Component\Activity\ActivityPresentationContext;
use Symfony\Contracts\Translation\TranslatorInterface;

class Trimp extends AbstractBox
{
    public function __construct(
        ActivityPresentationContext $context,
        TranslatorInterface $translator
    ) {
        parent::__construct(
            (string) $context->activity()
                ->trimp(),
            '',
            $translator->trans('TRIMP'),
            '',
            'trimp'
        );
    }
}
