<?php

declare(strict_types=1);

namespace Runalyze\Profile\Sport;

use Runalyze\Metrics\Velocity\Unit\PaceEnum;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * #TSC add new sport "Bouldern"
 * @codeCoverageIgnore
 */
class Bouldering extends AbstractSport
{
    public function __construct(
        private readonly ?TranslatorInterface $translator = null
    ) {
        parent::__construct(SportProfile::BOULDERING);
    }

    public function getIconClass(): string
    {
        return 'icons8-Bouldern';
    }

    public function getName(): string
    {
        // #TSC: german text, so we need no translation
        return ($this->translator ?? TranslatorRegistry::translator())->trans('Bouldering');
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

    public function getPaceUnitEnum(): int
    {
        return PaceEnum::SECONDS_PER_KILOMETER;
    }

    public function usesShortDisplay(): bool
    {
        return false;
    }
}
