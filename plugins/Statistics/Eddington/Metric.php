<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\Eddington;

use App\Component\Configuration\Parameter\DistanceUnitSystem;
use Symfony\Contracts\Translation\TranslatorInterface;

enum Metric: string
{
    case Distance = 'distance';
    case Duration = 'duration';
    case Elevation = 'elevation';
    case Trimp = 'trimp';

    public function label(TranslatorInterface $translator): string
    {
        return match ($this) {
            self::Distance => $translator->trans('Distance'),
            self::Duration => $translator->trans('Duration'),
            self::Elevation => $translator->trans('Elevation'),
            self::Trimp => $translator->trans('TRIMP'),
        };
    }

    public function unit(DistanceUnitSystem $units): string
    {
        return match ($this) {
            self::Distance => $units->distanceUnit(),
            self::Duration => 'min',
            self::Elevation => $units->elevationUnit(),
            self::Trimp => '',
        };
    }

    /**
     * @param float $value [km], [s], [m] or TRIMP
     */
    public function inUnit(float $value, DistanceUnitSystem $units): float
    {
        return match ($this) {
            // Distances are stored in steps of 10 m, so 10 miles are stored as 16.09 km, which is 9.998 miles.
            self::Distance => round($value * $units->distanceToPreferredUnitFactor(), 2),
            self::Duration => $value / 60,
            self::Elevation => $units->isImperial() ? round($value * DistanceUnitSystem::FEET_MULTIPLIER / 1000) : $value,
            self::Trimp => $value,
        };
    }
}
