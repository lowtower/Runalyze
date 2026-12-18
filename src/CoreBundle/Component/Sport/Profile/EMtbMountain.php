<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Sport\Profile;

use Runalyze\Metrics\Velocity\Unit\PaceEnum;
use Runalyze\Profile\Sport\SportProfile;
use Symfony\Contracts\Translation\TranslatorInterface;

class EMtbMountain extends AbstractSport
{
    public function __construct()
    {
        parent::__construct(SportProfile::E_MTB_MOUNTAIN);
    }

    public function getIconClass(): string
    {
        return 'icons8-Mountain-Biking';
    }

    public function getName(TranslatorInterface $translator): string
    {
        return $translator->trans('E-MTB Berg');
    }

    public function getCaloriesPerHour(): int
    {
        return 450;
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

    public function getPaceUnitEnum(): int
    {
        return PaceEnum::KILOMETER_PER_HOUR;
    }

    public function usesShortDisplay(): bool
    {
        return false;
    }
}
