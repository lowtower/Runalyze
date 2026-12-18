<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter;

use Runalyze\Parameter\Select;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Activity route break
 * @author Hannes Christiansen
 */
class ActivityRouteBreak extends Select
{
    /**
     * No break
     */
    public const string NO_BREAK = 'no';

    public function __construct(TranslatorInterface $translator)
    {
        parent::__construct('15', [
            'options' => [
                // see Runalyze\Bundle\CoreBundle\Component\Map\ActivityRoute::findLimitForPauses
                self::NO_BREAK => $translator->trans('never'),
                '15' => $translator->trans('at too big distance (15s)'),
                '30' => $translator->trans('at too big distance (30s)'),
                '60' => $translator->trans('at too big distance (60s)'),
                '120' => $translator->trans('at too big distance (120s)'),
                '240' => $translator->trans('at too big distance (240s)'),
                '300' => $translator->trans('at too big distance (300s)'),
                '600' => $translator->trans('at too big distance (600s)'),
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
