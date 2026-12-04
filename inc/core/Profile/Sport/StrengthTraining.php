<?php

declare(strict_types=1);

namespace Runalyze\Profile\Sport;

use Runalyze\Metrics\Velocity\Unit\PaceEnum;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * #TSC add new sport "Krafttraining"
 * @codeCoverageIgnore
 */
class StrengthTraining extends AbstractSport
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct(SportProfile::STRENGTH_TRAINING);
    }

    public function getIconClass(): string
    {
        return 'icons8-Weightlift';
    }

    public function getName(): string
    {
        // #TSC: translation is available
        return $this->translator->trans('Krafttraining');
    }

    public function getCaloriesPerHour(): int
    {
        return 260;
    }

    public function getAverageHeartRate(): int
    {
        return 105;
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
        return PaceEnum::KILOMETER_PER_HOUR;
    }

    public function usesShortDisplay(): bool
    {
        return false;
    }
}
