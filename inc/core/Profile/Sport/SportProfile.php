<?php

declare(strict_types=1);

namespace Runalyze\Profile\Sport;

use InvalidArgumentException;
use Runalyze\Common\Enum\AbstractEnum;
use Runalyze\Util\InterfaceChoosable;
use Symfony\Contracts\Translation\TranslatorInterface;

class SportProfile extends AbstractEnum implements InterfaceChoosable
{
    public const int GENERIC = 0;

    public const int RUNNING = 1;

    public const int CYCLING = 2;

    public const int SWIMMING = 3;

    public const int ROWING = 4;

    public const int HIKING = 5;

    public const int MOUNTAINEERING = 6;

    public const int SNOW_SHOEING = 7;

    public const int CROSS_COUNTRY_SKIING = 8;

    public const int BOULDERING = 9;

    public const int CLIMBING_INDOOR = 10;

    public const int STRENGTH_TRAINING = 11;

    public const int E_MTB_MOUNTAIN = 12;

    public const int HIIT_CARDIO = 13;

    /**
     * @throws InvalidArgumentException
     */
    public static function get(int|string $enum, ?TranslatorInterface $translator = null): AbstractSport
    {
        $class = [
            self::GENERIC => Generic::class,
            self::RUNNING => Running::class,
            self::CYCLING => Cycling::class,
            self::SWIMMING => Swimming::class,
            self::ROWING => Rowing::class,
            self::HIKING => Hiking::class,
            self::MOUNTAINEERING => Mountaineering::class,
            self::SNOW_SHOEING => SnowShoeing::class,
            self::CROSS_COUNTRY_SKIING => CrossCountrySkiing::class,
            self::BOULDERING => Bouldering::class,
            self::CLIMBING_INDOOR => ClimbingIndoor::class,
            self::STRENGTH_TRAINING => StrengthTraining::class,
            self::E_MTB_MOUNTAIN => EMtbMountain::class,
            self::HIIT_CARDIO => HiitCardio::class,
        ][$enum] ?? throw new InvalidArgumentException('Invalid enum "' . $enum . '".');

        return new $class($translator);
    }

    /**
     * @return array<string, int>
     */
    public static function getChoices(?TranslatorInterface $translator = null): array
    {
        $choices = [];

        foreach (self::getEnum() as $enum) {
            $choices[self::get($enum, $translator)->getName()] = $enum;
        }

        return $choices;
    }
}
