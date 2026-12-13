<?php

declare(strict_types=1);

/**
 * This file contains class::Energy
 * @package Runalyze\View\Activity\Box
 */

namespace Runalyze\View\Activity\Box;

use Runalyze\View\Activity\Context;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for energy
 *
 * @author Hannes Christiansen
 * @author Michael Pohl
 * @package Runalyze\View\Activity\Box
 */
class Energy extends ValueBox
{
    public function __construct(
        Context $Context,
        ?TranslatorInterface $translator = null
    ) {
        parent::__construct(
            $Context->dataview()->energy()
        );
    }
}
