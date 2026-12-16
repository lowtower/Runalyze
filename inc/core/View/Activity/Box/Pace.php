<?php

declare(strict_types=1);

/**
 * This file contains class::Pace
 * @package Runalyze\View\Activity\Box
 */

namespace Runalyze\View\Activity\Box;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\PaceFormatter;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for pace
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Box
 */
class Pace extends AbstractBox
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ActivityPresentationContext $Context,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        $formatter = new PaceFormatter($Context->sport()->getSpeedUnit());

        parent::__construct(
            $formatter->value($Context->dataview()->paceInSecondsPerKilometer()),
            $formatter->appendix(),
            $this->translator->trans('avg.') . ' ' . ($formatter->isTimeFormat() ? $this->translator->trans('Pace') : $this->translator->trans('Speed'))
        );
    }
}
