<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Sport\Profile;

use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Runalyze\Profile\Sport\SportProfile;
use Symfony\Contracts\Translation\TranslatorInterface;

abstract class AbstractSport
{
    public function __construct(
        private readonly int $enum
    ) {}

    abstract public function getIconClass(): string;

    abstract public function getName(TranslatorInterface $translator): string;

    abstract public function getCaloriesPerHour(): int;

    abstract public function getAverageHeartRate(): int;

    abstract public function hasDistances(): bool;

    abstract public function hasPower(): bool;

    abstract public function isOutside(): bool;

    abstract public function getPaceUnit(): PaceUnit;

    abstract public function usesShortDisplay(): bool;

    public function getInternalProfileEnum(): int
    {
        return $this->enum;
    }

    final public function isCustom(): bool
    {
        return $this->enum === SportProfile::GENERIC;
    }

    final public function isRunning(): bool
    {
        return $this->enum === SportProfile::RUNNING;
    }

    final public function isCycling(): bool
    {
        return $this->enum === SportProfile::CYCLING || $this->enum === SportProfile::E_MTB_MOUNTAIN;
    }

    final public function isSwimming(): bool
    {
        return $this->enum === SportProfile::SWIMMING;
    }
}
