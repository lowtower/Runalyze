<?php

declare(strict_types=1);

namespace Runalyze;

use DateTimeImmutable;
use Runalyze\Bundle\CoreBundle\Component\Configuration\TimezoneChoices;

/**
 * Class: Timezone
 * @author Hannes Christiansen <hannes@runalyze.de>
 * @author Michael Pohl <michael@runalyze.de>
 * @package Runalyze
 */
class Timezone
{
    /**
     * @return array<string, int>
     */
    public static function getChoices(): array
    {
        return array_flip(self::listTimezones());
    }

    /**
     * @return array<int, string>
     */
    public static function listTimezones(): array
    {
        return TimezoneChoices::at(new DateTimeImmutable());
    }
}
