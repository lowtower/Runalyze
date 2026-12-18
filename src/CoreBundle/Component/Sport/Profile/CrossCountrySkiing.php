<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Sport\Profile;

use Runalyze\Metrics\Velocity\Unit\PaceEnum;
use Runalyze\Profile\Sport\SportProfile;
use Symfony\Contracts\Translation\TranslatorInterface;

class CrossCountrySkiing extends AbstractSport
{
    public function __construct()
    {
        parent::__construct(SportProfile::CROSS_COUNTRY_SKIING);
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

    public function getPaceUnitEnum(): int
    {
        return PaceEnum::KILOMETER_PER_HOUR;
    }

    public function usesShortDisplay(): bool
    {
        return false;
    }
}
