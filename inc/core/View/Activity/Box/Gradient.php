<?php

declare(strict_types=1);

/**
 * This file contains class::Gradient
 * @package Runalyze\View\Activity\Box
 */

namespace Runalyze\View\Activity\Box;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for gradient
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Box
 */
class Gradient extends AbstractBox
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ActivityPresentationContext $Context,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct(
            \Helper::Unknown(substr($Context->dataview()->gradientInPercent(), 0, -11), '-'),
            '&#37;',
            $this->translator->trans('avg.') . ' ' . $this->translator->trans('Gradient')
        );
    }
}
