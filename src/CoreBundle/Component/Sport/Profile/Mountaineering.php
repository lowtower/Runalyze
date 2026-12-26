<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Sport\Profile;

use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Symfony\Contracts\Translation\TranslatorInterface;

class Mountaineering extends AbstractSport
{
    public function __construct()
    {
        parent::__construct(InternalSport::Mountaineering);
    }

    public function getIconClass(): string
    {
        return 'icons8-Mountaineering';
    }

    public function getName(TranslatorInterface $translator): string
    {
        // #TSC: german text, so we need no translation
        return $translator->trans('Bergsteigen');
    }

    public function getCaloriesPerHour(): int
    {
        return 540;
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
