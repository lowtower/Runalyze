<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Weather;

use Symfony\Contracts\Translation\TranslatorInterface;

class CardinalDirection
{
    /**
     * Direction in degree
     */
    protected float $Value;

    public function __construct(
        float $degrees,
        private readonly TranslatorInterface $translator
    ) {
        $this->setDegree($degrees);
    }

    public function setDegree(float $degrees): self
    {
        $this->Value = $degrees === null ? null : (float) $degrees;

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
    public static function getDirection(float $bearing, TranslatorInterface $translator): string
    {
        return match (true) {
            $bearing >= 337.5, $bearing < 22.5 => $translator->trans('N'),
            $bearing < 67.5 => $translator->trans('NE'),
            $bearing < 112.5 => $translator->trans('E'),
            $bearing < 157.5 => $translator->trans('SE'),
            $bearing < 202.5 => $translator->trans('S'),
            $bearing < 247.5 => $translator->trans('SW'),
            $bearing < 292.5 => $translator->trans('W'),
            $bearing < 337.5 => $translator->trans('NW'),
            default => '?',
        };
    }
}
