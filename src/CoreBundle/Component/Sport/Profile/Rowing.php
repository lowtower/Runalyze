<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Sport\Profile;

use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Symfony\Contracts\Translation\TranslatorInterface;

class Rowing extends AbstractSport
{
    public function __construct()
    {
        parent::__construct(InternalSport::Rowing);
    }

    public function getIconClass(): string
    {
        return 'icons8-Rowing';
    }

    public function getName(TranslatorInterface $translator): string
    {
        return $translator->trans('Rowing');
    }

    public function getCaloriesPerHour(): int
    {
        return 510;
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
        return false;
    }

    public function isOutside(): bool
    {
        return false;
    }

    public function getPaceUnit(): PaceUnit
    {
        return PaceUnit::SecondsPer500m;
    }

    public function usesShortDisplay(): bool
    {
        return false;
    }
}
