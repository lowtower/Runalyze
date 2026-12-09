<?php

declare(strict_types=1);

namespace Runalyze\Profile\Sport;

use Runalyze\Metrics\Velocity\Unit\PaceEnum;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * #TSC add new sport "Schneeschuh"
 * @codeCoverageIgnore
 */
class SnowShoeing extends AbstractSport
{
    public function __construct(
        private readonly ?TranslatorInterface $translator = null
    ) {
        parent::__construct(SportProfile::SNOW_SHOEING);
    }

    public function getIconClass(): string
    {
        return 'icons8-SnowShoeing';
    }

    public function getName(): string
    {
        // #TSC: german text, so we need no translation
        return ($this->translator ?? TranslatorRegistry::translator())->trans('Schneeschuh');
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
