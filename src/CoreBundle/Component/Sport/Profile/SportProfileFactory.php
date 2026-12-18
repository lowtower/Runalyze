<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Sport\Profile;

use InvalidArgumentException;
use Runalyze\Profile\Sport\SportProfile;
use Symfony\Contracts\Translation\TranslatorInterface;

final class SportProfileFactory
{
    private const array PROFILES = [
        SportProfile::GENERIC => Generic::class,
        SportProfile::RUNNING => Running::class,
        SportProfile::CYCLING => Cycling::class,
        SportProfile::SWIMMING => Swimming::class,
        SportProfile::ROWING => Rowing::class,
        SportProfile::HIKING => Hiking::class,
        SportProfile::MOUNTAINEERING => Mountaineering::class,
        SportProfile::SNOW_SHOEING => SnowShoeing::class,
        SportProfile::CROSS_COUNTRY_SKIING => CrossCountrySkiing::class,
        SportProfile::BOULDERING => Bouldering::class,
        SportProfile::CLIMBING_INDOOR => ClimbingIndoor::class,
        SportProfile::STRENGTH_TRAINING => StrengthTraining::class,
        SportProfile::E_MTB_MOUNTAIN => EMtbMountain::class,
        SportProfile::HIIT_CARDIO => HiitCardio::class,
    ];

    /**
     * @throws InvalidArgumentException
     */
    public static function get(int|string $enum): AbstractSport
    {
        $class = self::PROFILES[$enum] ?? throw new InvalidArgumentException('Invalid enum "' . $enum . '".');

        return new $class();
    }

    /**
     * @return array<string, int>
     */
    public static function getChoices(TranslatorInterface $translator): array
    {
        $choices = [];

        foreach (SportProfile::getEnum() as $enum) {
            $choices[self::get($enum)->getName($translator)] = $enum;
        }

        return $choices;
    }
}
