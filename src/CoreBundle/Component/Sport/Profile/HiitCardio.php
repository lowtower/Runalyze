<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Sport\Profile;

use Runalyze\Metrics\Velocity\Unit\PaceEnum;
use Runalyze\Profile\Sport\SportProfile;
use Symfony\Contracts\Translation\TranslatorInterface;

class HiitCardio extends AbstractSport
{
    public function __construct()
    {
        parent::__construct(SportProfile::HIIT_CARDIO);
    }

    public function getIconClass(): string
    {
        return 'icons8-Pushups';
    }

    public function getName(TranslatorInterface $translator): string
    {
        // #TSC: translation is available
        return $translator->trans('HIIT Cardio');
    }

    public function getCaloriesPerHour(): int
    {
        return 700;
    }

    public function getAverageHeartRate(): int
    {
        return 135;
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

    public function getPaceUnitEnum(): int
    {
        return PaceEnum::KILOMETER_PER_HOUR;
    }

    public function usesShortDisplay(): bool
    {
        return false;
    }
}
