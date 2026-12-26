<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Sport\Profile;

use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Symfony\Contracts\Translation\TranslatorInterface;

class ClimbingIndoor extends AbstractSport
{
    public function __construct()
    {
        parent::__construct(InternalSport::ClimbingIndoor);
    }

    public function getIconClass(): string
    {
        return 'icons8-Climbing';
    }

    public function getName(TranslatorInterface $translator): string
    {
        // #TSC: german text, so we need no translation
        return $translator->trans('Climbing Indoor');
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
        return PaceUnit::SecondsPerKilometer;
    }

    public function usesShortDisplay(): bool
    {
        return false;
    }
}
