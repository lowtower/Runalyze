<?php

declare(strict_types=1);

namespace App\Component\Sport;

/**
 * Sports with a predefined profile. The values are stored in the database.
 */
enum InternalSport: int
{
    case Generic = 0;

    case Running = 1;

    case Cycling = 2;

    case Swimming = 3;

    case Rowing = 4;

    case Hiking = 5;

    case Mountaineering = 6;

    case SnowShoeing = 7;

    case CrossCountrySkiing = 8;

    case Bouldering = 9;

    case ClimbingIndoor = 10;

    case StrengthTraining = 11;

    case EMtbMountain = 12;

    case HiitCardio = 13;

    /**
     * The numbers are the values of "sport" and "sub_sport" in the FIT SDK.
     */
    public static function fromFit(int $sport, int $subSport = 0): self
    {
        return match ([$sport, $subSport]) {
            [2, 47] => self::EMtbMountain, // cycling, e_bike_mountain
            [10, 20] => self::StrengthTraining, // training, strength_training
            [10, 26] => self::HiitCardio, // training, cardio_training
            [31, 68] => self::ClimbingIndoor, // rock_climbing, indoor_climbing
            [31, 69] => self::Bouldering, // rock_climbing, bouldering
            default => self::fromFitSport($sport),
        };
    }

    private static function fromFitSport(int $sport): self
    {
        return match ($sport) {
            1 => self::Running, // running
            2, 21 => self::Cycling, // cycling, e_biking
            5 => self::Swimming, // swimming
            11, 17 => self::Hiking, // walking, hiking
            12 => self::CrossCountrySkiing, // cross_country_skiing
            15 => self::Rowing, // rowing
            16 => self::Mountaineering, // mountaineering
            35 => self::SnowShoeing, // snowshoeing
            62 => self::HiitCardio, // hiit
            default => self::Generic,
        };
    }

    /**
     * @return string|null null for sports without a profile
     */
    public function englishName(): ?string
    {
        return match ($this) {
            self::Generic => null,
            self::Running => 'running',
            self::Cycling => 'cycling',
            self::Swimming => 'swimming',
            self::Rowing => 'rowing',
            self::Hiking => 'hiking',
            self::Mountaineering => 'mountaineering',
            self::SnowShoeing => 'snowshoeing',
            self::CrossCountrySkiing => 'cross-country skiing',
            self::Bouldering => 'bouldering',
            self::ClimbingIndoor => 'indoor climbing',
            self::StrengthTraining => 'strength training',
            self::EMtbMountain => 'e-mtb',
            self::HiitCardio => 'cardio',
        };
    }

    public static function fromEnglishName(string $name): self
    {
        return match (mb_strtolower($name)) {
            'run', 'running' => self::Running,
            'cycle', 'cycling', 'bike', 'biking', 'ergometer' => self::Cycling,
            'swim', 'swimming' => self::Swimming,
            'hiking' => self::Hiking,
            'mountaineering' => self::Mountaineering,
            'rowing' => self::Rowing,
            'snowshoeing' => self::SnowShoeing,
            'cross-country skiing' => self::CrossCountrySkiing,
            'strength training' => self::StrengthTraining,
            'indoor climbing', 'indoorclimbing', 'climbingindoor' => self::ClimbingIndoor,
            'bouldering' => self::Bouldering,
            'e-mtb' => self::EMtbMountain,
            'hiit', 'cardio' => self::HiitCardio,
            default => self::Generic,
        };
    }
}
