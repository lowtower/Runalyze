<?php

declare(strict_types=1);

/**
 * This file contains class::VerticalRatio
 * @package Runalyze\View\Activity\Box
 */

namespace Runalyze\View\Activity\Box;

use Runalyze\Activity;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for vertical ratio
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Box
 */
class VerticalRatio extends ValueBox
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ActivityPresentationContext $Context,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct(
            new Activity\VerticalRatio($Context->activity()->verticalRatio() ?? 0, $this->translator)
        );
    }
}
