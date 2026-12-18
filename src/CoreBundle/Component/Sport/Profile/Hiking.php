<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Sport\Profile;

use Runalyze\Metrics\Velocity\Unit\PaceEnum;
use Runalyze\Profile\Sport\SportProfile;
use Symfony\Contracts\Translation\TranslatorInterface;

class Hiking extends AbstractSport
{
    public function __construct()
    {
        parent::__construct(SportProfile::HIKING);
    }

    public function getIconClass(): string
    {
        return 'icons8-Trekking';
    }

    public function getName(TranslatorInterface $translator): string
    {
        return $translator->trans('Hiking');
    }

    public function getCaloriesPerHour(): int
    {
        return 340;
    }

    public function getAverageHeartRate(): int
    {
        return 100;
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

    public function getPaceUnitEnum(): int
    {
        return PaceEnum::KILOMETER_PER_HOUR;
    }

    public function usesShortDisplay(): bool
    {
        return false;
    }
}
