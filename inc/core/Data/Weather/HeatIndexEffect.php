<?php

declare(strict_types=1);

namespace Runalyze\Data\Weather;

use Runalyze\Bundle\CoreBundle\Component\Html\TooltipRenderer;
use Runalyze\Common\Enum\AbstractEnum;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Heat index effect as defined by the U.S. National Oceanic and Atmospheric Administration
 *
 * @see http://www.nws.noaa.gov/os/heat/heat_index.shtml
 */
class HeatIndexEffect extends AbstractEnum
{
    public const int NO_EFFECT = 0;

    public const int CAUTION = 1;

    public const int EXTREME_CAUTION = 2;

    public const int DANGER = 3;

    public const int EXTREME_DANGER = 4;

    /**
     * @param float $value value (in Fahrenheit)
     * @return int internal enum
     */
    public static function levelFor(float $value): int
    {
        if ($value >= 130) {
            return self::EXTREME_DANGER;
        }

        if ($value >= 105) {
            return self::DANGER;
        }

        if ($value >= 91) {
            return self::EXTREME_CAUTION;
        }

        if ($value >= 80) {
            return self::CAUTION;
        }

        return self::NO_EFFECT;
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
            self::NO_EFFECT => $translator->trans('No effect'),
            self::CAUTION => $translator->trans('Caution'),
            self::EXTREME_CAUTION => $translator->trans('Extreme caution'),
            self::DANGER => $translator->trans('Danger'),
            self::EXTREME_DANGER => $translator->trans('Extreme danger'),
            default => throw new \InvalidArgumentException(sprintf('Provided level %u is invalid.', $enum)),
        };
    }

    /**
     * @param int $enum internal enum
     * @codeCoverageIgnore
     */
    public static function colorFor(int $enum): string
    {
        return match ($enum) {
            self::CAUTION => '#ffc930',
            self::EXTREME_CAUTION => '#ff6530',
            self::DANGER => '#e04b27',
            self::EXTREME_DANGER => '#c1321d',
            default => '#ccc',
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
            self::NO_EFFECT => $translator->trans('Temperature and humidity should not have any effect.'),
            self::CAUTION => $translator->trans('Fatigue is possible with prolonged exposure and activity. Continuing activity could result in heat cramps.'),
            self::EXTREME_CAUTION => $translator->trans('Heat cramps and heat exhaustion are possible. Continuing activity could result in heat stroke.'),
            self::DANGER => $translator->trans('Heat cramps and heat exhaustion are likely; heat stroke is probable with continued activity.'),
            self::EXTREME_DANGER => $translator->trans('Heat stroke is imminent.'),
            default => throw new \InvalidArgumentException(sprintf('Provided level %u is invalid.', $enum)),
        };
    }

    /**
     * @param int $enum internal enum
     * @codeCoverageIgnore
     */
    public static function icon(int $enum, ?TranslatorInterface $translator = null): string
    {
        $translator ??= TranslatorRegistry::translator();

        $attributes = TooltipRenderer::attributes(self::label($enum, $translator) . '<br>' . self::description($enum, $translator), doubleEncode: false, renderEmpty: true);

        return '<i ' . $attributes . ' class="fa fa-fw ' . self::fontIconName($enum) . ' atRight" style="color:' . self::colorFor($enum) . '"></i>';
    }

    /**
     * @param int $enum internal enum
     * @codeCoverageIgnore
     */
    public static function fontIconName(int $enum): string
    {
        return match ($enum) {
            self::CAUTION, self::EXTREME_CAUTION, self::DANGER, self::EXTREME_DANGER => 'fa-exclamation-triangle',
            default => 'fa-check',
        };
    }
}
