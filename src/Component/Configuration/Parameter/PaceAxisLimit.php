<?php

declare(strict_types=1);

namespace App\Component\Configuration\Parameter;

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
            0 => $translator->trans('automatic'),
            60 => '1:00 min/km',
            120 => '2:00 min/km',
            180 => '3:00 min/km',
            240 => '4:00 min/km',
            300 => '5:00 min/km',
            360 => '6:00 min/km',
            420 => '7:00 min/km',
            480 => '8:00 min/km',
            540 => '9:00 min/km',
            600 => '10:00 min/km',
            660 => '11:00 min/km',
            720 => '12:00 min/km',
            780 => '13:00 min/km',
            840 => '14:00 min/km',
            900 => '15:00 min/km',
        ]);
    }

    final public function automatic(): bool
    {
        return $this->value() == self::AUTO;
    }
}
