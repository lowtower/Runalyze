<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Sport\Profile;

use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Symfony\Contracts\Translation\TranslatorInterface;

class StrengthTraining extends AbstractSport
{
    public function __construct()
    {
        parent::__construct(InternalSport::StrengthTraining);
    }

    public function getIconClass(): string
    {
        return 'icons8-Weightlift';
    }

    public function getName(TranslatorInterface $translator): string
    {
        // #TSC: translation is available
        return $translator->trans('Krafttraining');
    }

    public function getCaloriesPerHour(): int
    {
        return 260;
    }

    public function getAverageHeartRate(): int
    {
        return 105;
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
