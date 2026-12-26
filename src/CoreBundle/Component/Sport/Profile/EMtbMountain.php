<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Sport\Profile;

use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Symfony\Contracts\Translation\TranslatorInterface;

class EMtbMountain extends AbstractSport
{
    public function __construct()
    {
        parent::__construct(InternalSport::EMtbMountain);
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

    public function getPaceUnit(): PaceUnit
    {
        return PaceUnit::KilometerPerHour;
    }

    public function usesShortDisplay(): bool
    {
        return false;
    }
}
