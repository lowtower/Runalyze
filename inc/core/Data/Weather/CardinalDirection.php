<?php

/**
 * This file contains class::Temperature
 * @package Runalyze\Data\Weather
 */

namespace Runalyze\Data\Weather;

use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

class CardinalDirection
{
    /**
     * Direction in degree
     */
    protected float $Value;

    public function __construct(
        float $degrees,
        private readonly ?TranslatorInterface $translator = null
    ) {
        $this->setDegree($degrees);
    }

    /**
     * @return \Runalyze\Data\Weather\CardinalDirection $this-reference
     */
    public function setDegree(float $degrees): self
    {
        $this->Value = $degrees;

        return $this;
    }

    public function value(): float
    {
        return $this->Value;
    }

    public function string(): string
    {
        return self::getDirection($this->Value, $this->translator);
    }

    /**
     * Get cardinal direction
     */
    public static function getDirection(float $bearing, ?TranslatorInterface $translator = null): string
    {
        $translator ??= TranslatorRegistry::translator();

        if ($bearing >= 337.5 || $bearing < 22.5) {
            return $translator->trans('N');
        }

        $cardinalDirections = [
            $translator->trans('N') => [337.5, 22.5],
            $translator->trans('NE') => [22.5, 67.5],
            $translator->trans('E') => [67.5, 112.5],
            $translator->trans('SE') => [112.5, 157.5],
            $translator->trans('S') => [157.5, 202.5],
            $translator->trans('SW') => [202.5, 247.5],
            $translator->trans('W') => [247.5, 292.5],
            $translator->trans('NW') => [292.5, 337.5],
        ];

        foreach ($cardinalDirections as $dir => $angles) {
            if ($bearing >= $angles[0] && $bearing < $angles[1]) {
                return $dir;
            }
        }

        return '?';
    }
}
