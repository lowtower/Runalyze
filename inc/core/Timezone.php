<?php

declare(strict_types=1);

namespace Runalyze;

use DateTimeImmutable;
use DateTimeZone;
use Runalyze\Bundle\CoreBundle\Component\Configuration\TimezoneChoices;
use Runalyze\Util\InterfaceChoosable;

/**
 * Class: Timezone
 * @author Hannes Christiansen <hannes@runalyze.de>
 * @author Michael Pohl <michael@runalyze.de>
 * @package Runalyze
 */
class Timezone implements InterfaceChoosable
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

    public static function isValidTimezone(string $timezone): bool
    {
        try {
            new DateTimeZone($timezone);
        } catch (\Exception) {
            return false;
        }

        return true;
    }
}
