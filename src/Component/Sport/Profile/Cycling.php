<?php

declare(strict_types=1);

namespace App\Component\Sport\Profile;

use App\Component\Sport\InternalSport;
use App\Component\Unit\PaceUnit;
use Symfony\Contracts\Translation\TranslatorInterface;

class Cycling extends AbstractSport
{
    public function __construct()
    {
        parent::__construct(InternalSport::Cycling);
    }

    public function getIconClass(): string
    {
        return 'icons8-Regular-Biking';
    }

    public function getName(TranslatorInterface $translator): string
    {
        return $translator->trans('Cycling');
    }

    public function getCaloriesPerHour(): int
    {
        return 770;
    }

    public function getAverageHeartRate(): int
    {
        return 120;
    }

    public function hasDistances(): bool
    {
        return true;
    }

    public function hasPower(): bool
    {
        return true;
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
