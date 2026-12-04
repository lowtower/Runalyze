<?php

declare(strict_types=1);

namespace Runalyze\Profile\Sport;

use Runalyze\Metrics\Velocity\Unit\PaceEnum;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @codeCoverageIgnore
 */
class Running extends AbstractSport
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct(SportProfile::RUNNING);
    }

    public function getIconClass(): string
    {
        return 'icons8-Running';
    }

    public function getName(): string
    {
        return $this->translator->trans('Running');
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

    public function getPaceUnitEnum(): int
    {
        return PaceEnum::SECONDS_PER_KILOMETER;
    }

    public function usesShortDisplay(): bool
    {
        return false;
    }
}
