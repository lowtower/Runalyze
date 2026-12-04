<?php

declare(strict_types=1);

/**
 * This file contains class::TrainingEffectLevel
 * @package Runalyze\Activity
 */

namespace Runalyze\Activity;

use Runalyze\Common\Enum\AbstractEnum;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Enum for training effect levels
 *
 * @see https://www.firstbeat.com/en/consumer-products/features/#training-effect
 * @package Runalyze\Activity
 */
class TrainingEffectLevel extends AbstractEnum
{
    public const int EASY = 1;

    public const int MAINTAINING = 2;

    public const int IMPROVING = 3;

    public const int HIGHLY_IMPROVING = 4;

    public const int OVERREACHING = 5;

    /**
     * @param float $value value between 1.0 and 5.0
     * @return int internal enum
     * @throws \InvalidArgumentException
     */
    public static function levelFor(float $value): int
    {
        if ($value < 1.0 || $value > 5.0) {
            throw new \InvalidArgumentException(sprintf('Provided training effect %s is invalid.', $value));
        }

        if ($value === 5.0) {
            return self::OVERREACHING;
        }

        if ($value >= 4.0) {
            return self::HIGHLY_IMPROVING;
        }

        if ($value >= 3.0) {
            return self::IMPROVING;
        }

        if ($value >= 2.0) {
            return self::MAINTAINING;
        }

        return self::EASY;
    }

    /**
     * @param int $enum internal enum
     * @throws \InvalidArgumentException
     * @codeCoverageIgnore
     */
    public static function label(int $enum, ?TranslatorInterface $translator = null): string
    {
        $translator ??= TranslatorRegistry::translator();

        return match ($enum) {
            self::EASY => $translator->trans('Easy'),
            self::MAINTAINING => $translator->trans('Maintaining workout'),
            self::IMPROVING => $translator->trans('Improving Fitness'),
            self::HIGHLY_IMPROVING => $translator->trans('Highly Improving'),
            self::OVERREACHING => $translator->trans('Overreaching'),
            default => throw new \InvalidArgumentException(sprintf('Provided level %u is invalid.', $enum)),
        };
    }

    /**
     * @param int $enum internal enum
     * @throws \InvalidArgumentException
     * @codeCoverageIgnore
     */
    public static function description(int $enum, ?TranslatorInterface $translator = null): string
    {
        $translator ??= TranslatorRegistry::translator();

        return match ($enum) {
            self::EASY => $translator->trans('Helps recovery (short activities). Improves endurance with longer activities (more than 40 minutes).'),
            self::MAINTAINING => $translator->trans('Maintains your aerobic fitness.'),
            self::IMPROVING => $translator->trans('Improves your aerobic fitness if repeated as part of your weekly training program.'),
            self::HIGHLY_IMPROVING => $translator->trans('Highly improves your aerobic fitness if repeated 1-2 times per week with adequate recovery time.'),
            self::OVERREACHING => $translator->trans('Causes temporary overload with high improvement. Train up to this number with extreme care. Requires additional recovery days.'),
            default => throw new \InvalidArgumentException(sprintf('Provided level %u is invalid.', $enum)),
        };
    }
}
