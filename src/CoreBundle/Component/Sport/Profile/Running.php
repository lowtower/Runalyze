<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Sport\Profile;

use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Symfony\Contracts\Translation\TranslatorInterface;

class Running extends AbstractSport
{
    public function __construct()
    {
        parent::__construct(InternalSport::Running);
    }

    public function getIconClass(): string
    {
        return 'icons8-Running';
    }

    public function getName(TranslatorInterface $translator): string
    {
        return $translator->trans('Running');
    }

    public function getCaloriesPerHour(): int
    {
        return 880;
    }

    public function getAverageHeartRate(): int
    {
        return 140;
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
        return PaceUnit::SecondsPerKilometer;
    }

    public function usesShortDisplay(): bool
    {
        return false;
    }
}
