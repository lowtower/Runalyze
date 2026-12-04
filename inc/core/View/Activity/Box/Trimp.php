<?php

declare(strict_types=1);

namespace Runalyze\View\Activity\Box;

use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity\Context;
use Symfony\Contracts\Translation\TranslatorInterface;

class Trimp extends AbstractBox
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        Context $context,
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
