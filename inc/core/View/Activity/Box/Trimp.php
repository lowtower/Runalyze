<?php

declare(strict_types=1);

namespace Runalyze\View\Activity\Box;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

class Trimp extends AbstractBox
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ActivityPresentationContext $context,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct(
            (string) $context->activity()
                ->trimp(),
            '',
            $this->translator->trans('TRIMP'),
            '',
            'trimp'
        );
    }
}
