<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter;

use Runalyze\Parameter\Select;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Activity route precision
 * @author Hannes Christiansen
 */
class ActivityRoutePrecision extends Select
{
    public function __construct(TranslatorInterface $translator)
    {
        parent::__construct('5', [
            'options' => [
                // see Runalyze\Bundle\CoreBundle\Component\Map\ActivityRoute::prepareLoops
                '1' => $translator->trans('every data point'),
                '2' => $translator->trans('every second data point'),
                '5' => $translator->trans('every fifth data point (recommended)'),
                '10' => $translator->trans('every tenth data point'),
                '20' => $translator->trans('every twentieth data point'),
            ],
        ]);
    }
}
