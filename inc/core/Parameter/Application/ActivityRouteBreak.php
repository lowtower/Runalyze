<?php

declare(strict_types=1);

/**
 * This file contains class::ActivityRouteBreak
 * @package Runalyze\Parameter\Application
 */

namespace Runalyze\Parameter\Application;

use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Activity route break
 * @author Hannes Christiansen
 * @package Runalyze\Parameter\Application
 */
class ActivityRouteBreak extends \Runalyze\Parameter\Select
{
    /**
     * No break
     */
    public const string NO_BREAK = 'no';

    private readonly TranslatorInterface $translator;

    public function __construct(
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct('15', [
            'options' => [
                // see Runalyze\Bundle\CoreBundle\Component\Map\ActivityRoute::findLimitForPauses
                self::NO_BREAK => $this->translator->trans('never'),
                '15' => $this->translator->trans('at too big distance (15s)'),
                '30' => $this->translator->trans('at too big distance (30s)'),
                '60' => $this->translator->trans('at too big distance (60s)'),
                '120' => $this->translator->trans('at too big distance (120s)'),
                '240' => $this->translator->trans('at too big distance (240s)'),
                '300' => $this->translator->trans('at too big distance (300s)'),
                '600' => $this->translator->trans('at too big distance (600s)'),
            ],
        ]);
    }

    /**
     * Never break?
     */
    public function never(): bool
    {
        return $this->value() == self::NO_BREAK;
    }
}
