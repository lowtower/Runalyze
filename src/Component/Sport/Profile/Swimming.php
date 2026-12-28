<?php

declare(strict_types=1);

namespace App\Component\Sport\Profile;

use App\Component\Sport\InternalSport;
use App\Component\Unit\PaceUnit;
use Symfony\Contracts\Translation\TranslatorInterface;

class Swimming extends AbstractSport
{
    public function __construct()
    {
        parent::__construct(InternalSport::Swimming);
    }

    public function getIconClass(): string
    {
        return 'icons8-Swimming';
    }

    public function getName(TranslatorInterface $translator): string
    {
        return $translator->trans('Swimming');
    }

    public function getCaloriesPerHour(): int
    {
        return 743;
    }

    public function getAverageHeartRate(): int
    {
        return 130;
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
        return false;
    }

    public function getPaceUnit(): PaceUnit
    {
        return PaceUnit::SecondsPer100m;
    }

    public function usesShortDisplay(): bool
    {
        return false;
    }
}
