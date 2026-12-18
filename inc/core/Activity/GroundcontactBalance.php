<?php

/**
 * This file contains class::GroundcontactBalance
 * @package Runalyze\Activity
 */

namespace Runalyze\Activity;

use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Groundcontact balance
 *
 * @author Hannes Christiansen
 * @package Runalyze\Activity
 */
class GroundcontactBalance implements ValueInterface
{
    /**
     * Format groundcontact balance
     */
    public static function format(int $basispoint, bool $withUnit = true): string
    {
        $string = $basispoint > 0 ? self::formatLeft($basispoint) . 'L/' . self::formatRight($basispoint) . 'R' : '-/-';

        return $string . ($withUnit ? '&nbsp;%' : '');
    }

    private readonly TranslatorInterface $translator;

    /**
     * @param int $BasisPoint [%oo L]
     */
    public function __construct(
        protected int $BasisPoint = 0,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
    }

    public function label(): string
    {
        return $this->translator->trans('Groundcontact balance');
    }

    public function unit(): string
    {
        return '%';
    }

    /**
     * Set groundcontact balance
     * @param int $basispoint [%oo L]
     * @return \Runalyze\Activity\GroundcontactBalance $this-reference
     */
    public function set(mixed $basispoint): self
    {
        $this->BasisPoint = $basispoint;

        return $this;
    }

    /**
     * Set groundcontact balance in percent
     * @param float $percent [% L]
     * @return \Runalyze\Activity\GroundcontactBalance $this-reference
     */
    public function setPercent(float $percent): self
    {
        $this->BasisPoint = (int) (100 * $percent);

        return $this;
    }

    /**
     * Get groundcontact balance
     * @return int [%oo]
     */
    public function value(): int
    {
        return $this->BasisPoint;
    }

    /**
     * Format value as string
     */
    public function string(bool $withUnit = true): string
    {
        if ($this->isKnown()) {
            $string = $this->leftInPercent() . 'L/' . $this->rightInPercent() . 'R';
        } else {
            $string = '-/-';
        }

        if ($withUnit) {
            return $string . '&nbsp;%';
        }

        return $string;
    }

    public function leftInPercent(): string
    {
        return self::formatLeft($this->BasisPoint);
    }

    public function rightInPercent(): string
    {
        return self::formatRight($this->BasisPoint);
    }

    private static function formatLeft(int $basispoint): string
    {
        return number_format($basispoint / 100, 1);
    }

    private static function formatRight(int $basispoint): string
    {
        return number_format(100 - $basispoint / 100, 1);
    }

    public function isKnown(): bool
    {
        return $this->BasisPoint > 0;
    }
}
