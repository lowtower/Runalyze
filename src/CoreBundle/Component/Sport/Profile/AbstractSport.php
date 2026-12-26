<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Sport\Profile;

use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Symfony\Contracts\Translation\TranslatorInterface;

abstract class AbstractSport
{
    public function __construct(
        private readonly InternalSport $enum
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

    public function getInternalProfileEnum(): InternalSport
    {
        return $this->enum;
    }

    final public function isCustom(): bool
    {
        return $this->enum === InternalSport::Generic;
    }

    final public function isRunning(): bool
    {
        return $this->enum === InternalSport::Running;
    }

    final public function isCycling(): bool
    {
        return $this->enum === InternalSport::Cycling || $this->enum === InternalSport::EMtbMountain;
    }

    final public function isSwimming(): bool
    {
        return $this->enum === InternalSport::Swimming;
    }
}
