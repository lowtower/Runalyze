<?php

declare(strict_types=1);

namespace Runalyze\View\Activity\Box;

use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity\Context;
use Symfony\Contracts\Translation\TranslatorInterface;

class FlightRatio extends AbstractBox
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        Context $context,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        $flightRatio = $context->activity()
            ->flightRatio();

        parent::__construct(
            $flightRatio !== null ? number_format(100 * $flightRatio, 1) : '-',
            '&#37;',
            $this->translator->trans('Flight ratio')
        );
    }
}
