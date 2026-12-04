<?php

declare(strict_types=1);

namespace Runalyze\Profile\Sport;

use Runalyze\Metrics\Velocity\Unit\PaceEnum;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * #TSC add new sport "Bergsteigen"
 * @codeCoverageIgnore
 */
class Mountaineering extends AbstractSport
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct(SportProfile::MOUNTAINEERING);
    }

    public function getIconClass(): string
    {
        return 'icons8-Mountaineering';
    }

    public function getName(): string
    {
        // #TSC: german text, so we need no translation
        return $this->translator->trans('Bergsteigen');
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

    public function getPaceUnitEnum(): int
    {
        return PaceEnum::KILOMETER_PER_HOUR;
    }

    public function usesShortDisplay(): bool
    {
        return false;
    }
}
