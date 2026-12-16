<?php

declare(strict_types=1);

/**
 * This file contains class::ActivityRoutePrecision
 * @package Runalyze\Parameter\Application
 */

namespace Runalyze\Parameter\Application;

use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Activity route precision
 * @author Hannes Christiansen
 * @package Runalyze\Parameter\Application
 */
class ActivityRoutePrecision extends \Runalyze\Parameter\Select
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct('5', [
            'options' => [
                // see Runalyze\Bundle\CoreBundle\Component\Map\ActivityRoute::prepareLoops
                '1' => $this->translator->trans('every data point'),
                '2' => $this->translator->trans('every second data point'),
                '5' => $this->translator->trans('every fifth data point (recommended)'),
                '10' => $this->translator->trans('every tenth data point'),
                '20' => $this->translator->trans('every twentieth data point'),
            ],
        ]);
    }
}
