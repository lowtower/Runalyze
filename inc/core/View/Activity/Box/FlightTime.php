<?php

namespace Runalyze\View\Activity\Box;

use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity\Context;
use Symfony\Contracts\Translation\TranslatorInterface;

class FlightTime extends AbstractBox
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        Context $context,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct(
            \Helper::Unknown(round($context->activity()->flightTime()), '-'),
            'ms',
            $this->translator->trans('Flight time')
        );
    }
}
