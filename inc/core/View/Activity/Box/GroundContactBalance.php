<?php

declare(strict_types=1);

/**
 * This file contains class::GroundContactBalance
 * @package Runalyze\View\Activity\Box
 */

namespace Runalyze\View\Activity\Box;

use Runalyze\Activity;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for ground contact balance
 *
 * @author Hannes Christiansen
 * @author Michael Pohl
 * @package Runalyze\View\Activity\Box
 */
class GroundContactBalance extends ValueBox
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ActivityPresentationContext $Context,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct(
            new Activity\GroundcontactBalance($Context->activity()->groundContactBalance() ?? 0, $this->translator)
        );
    }
}
