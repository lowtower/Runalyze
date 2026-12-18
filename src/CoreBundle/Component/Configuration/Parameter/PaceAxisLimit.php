<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter;

use Runalyze\Parameter\Select;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Pace axis limit
 * @author Hannes Christiansen
 */
abstract class PaceAxisLimit extends Select
{
    public const string AUTO = '0';

    public function __construct(TranslatorInterface $translator)
    {
        parent::__construct(self::AUTO, [
            'options' => [
                0 => $translator->trans('automatic'),
                60 => '1:00/km',
                120 => '2:00/km',
                180 => '3:00/km',
                240 => '4:00/km',
                300 => '5:00/km',
                360 => '6:00/km',
                420 => '7:00/km',
                480 => '8:00/km',
                540 => '9:00/km',
                600 => '10:00/km',
                660 => '11:00/km',
                720 => '12:00/km',
                780 => '13:00/km',
                840 => '14:00/km',
                900 => '15:00/km',
            ],
        ]);
    }

    final public function automatic(): bool
    {
        return $this->value() == self::AUTO;
    }
}
