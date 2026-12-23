<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Weather;

use InvalidArgumentException;
use Runalyze\Common\Enum\AbstractEnum;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Enum for weather sources and their internal ids
 *
 * @author Hannes Christiansen
 *
 * @extends AbstractEnum<int>
 */
final class Sources extends AbstractEnum
{
    public const int OPENWEATHERMAP = 1;

    public const int DBWEATHERCACHE = 2;

    public const int DARKSKY = 3;

    public const int METEOSTAT_NET = 4;

    public const int OPEN_METEO = 5;

    /**
     * @throws InvalidArgumentException
     */
    public static function stringFor(int $sourceId, TranslatorInterface $translator): string
    {
        return match ($sourceId) {
            self::DARKSKY => '<a href="https://darksky.net/poweredby/" target="_blank">Powered by Dark Sky</a>',
            self::OPENWEATHERMAP => '<a href="http://openweathermap.org/" target="_blank">openweathermap.org</a>',
            self::METEOSTAT_NET => '<a href="https://meteostat.net/" target="_blank">meteostat.net</a>',
            self::OPEN_METEO => '<a href="https://open-meteo.com/" target="_blank">open-meteo.com</a>',
            self::DBWEATHERCACHE => $translator->trans('internal database'),
            default => throw new InvalidArgumentException('Invalid source id'),
        };
    }
}
