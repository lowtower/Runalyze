<?php

declare(strict_types=1);

namespace App\Component\Sport\Profile;

use App\Component\Sport\InternalSport;
use App\Component\Unit\PaceUnit;
use Symfony\Contracts\Translation\TranslatorInterface;

class CrossCountrySkiing extends AbstractSport
{
    public function __construct()
    {
        parent::__construct(InternalSport::CrossCountrySkiing);
    }

    public function getIconClass(): string
    {
        return 'icons8-CrossCountrySkiing';
    }

    public function getName(TranslatorInterface $translator): string
    {
        // #TSC: german text, so we need no translation
        return $translator->trans('Langlauf');
    }

    public function getCaloriesPerHour(): int
    {
        return 500;
    }

    public function getAverageHeartRate(): int
    {
        return 115;
    }

    public function hasDistances(): bool
    {
        return true;
    }

    public function hasPower(): bool
    {
        return false;
    }

    public function isOutside(): bool
    {
        return true;
    }

    public function getPaceUnit(): PaceUnit
    {
        return PaceUnit::KilometerPerHour;
    }

    public function usesShortDisplay(): bool
    {
        return false;
    }
}
