<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Sport\Profile;

use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Symfony\Contracts\Translation\TranslatorInterface;

final class SportProfileFactory
{
    public static function get(InternalSport $sport): AbstractSport
    {
        return match ($sport) {
            InternalSport::Generic => new Generic(),
            InternalSport::Running => new Running(),
            InternalSport::Cycling => new Cycling(),
            InternalSport::Swimming => new Swimming(),
            InternalSport::Rowing => new Rowing(),
            InternalSport::Hiking => new Hiking(),
            InternalSport::Mountaineering => new Mountaineering(),
            InternalSport::SnowShoeing => new SnowShoeing(),
            InternalSport::CrossCountrySkiing => new CrossCountrySkiing(),
            InternalSport::Bouldering => new Bouldering(),
            InternalSport::ClimbingIndoor => new ClimbingIndoor(),
            InternalSport::StrengthTraining => new StrengthTraining(),
            InternalSport::EMtbMountain => new EMtbMountain(),
            InternalSport::HiitCardio => new HiitCardio(),
        };
    }

    /**
     * @return array<string, int>
     */
    public static function getChoices(TranslatorInterface $translator): array
    {
        $choices = [];

        foreach (InternalSport::cases() as $sport) {
            $choices[self::get($sport)->getName($translator)] = $sport->value;
        }

        return $choices;
    }
}
