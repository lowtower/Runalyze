<?php

declare(strict_types=1);

namespace App\Component\Sport\Profile;

use App\Component\Sport\InternalSport;
use App\Component\Unit\PaceUnit;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Fallback for user-defined sport types
 */
class Generic extends AbstractSport
{
    public function __construct()
    {
        parent::__construct(InternalSport::Generic);
    }

    public function getIconClass(): string
    {
        return 'icons8-Sports-Mode';
    }

    public function getName(TranslatorInterface $translator): string
    {
        return $translator->trans('Generic');
    }

    public function getCaloriesPerHour(): int
    {
        return 500;
    }

    public function getAverageHeartRate(): int
    {
        return 120;
    }

    public function hasDistances(): bool
    {
        return false;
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
        return PaceUnit::KilometerPerHour;
    }

    public function usesShortDisplay(): bool
    {
        return false;
    }
}
