<?php

declare(strict_types=1);

namespace Runalyze\Profile\Sport;

use Runalyze\Metrics\Velocity\Unit\PaceEnum;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * #TSC add new sport "ClimbingIndoor"
 * @codeCoverageIgnore
 */
class ClimbingIndoor extends AbstractSport
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct(SportProfile::CLIMBING_INDOOR);
    }

    public function getIconClass(): string
    {
        return 'icons8-Climbing';
    }

    public function getName(): string
    {
        // #TSC: german text, so we need no translation
        return $this->translator->trans('Climbing Indoor');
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
