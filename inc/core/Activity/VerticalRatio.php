<?php

/**
 * This file contains class::VerticalRatio
 * @package Runalyze\Activity
 */

namespace Runalyze\Activity;

use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @author Hannes Christiansen
 * @package Runalyze\Activity
 */
class VerticalRatio implements ValueInterface
{
    public static function format(int $permille, bool $withUnit = true): string
    {
        if ($permille > 0) {
            return number_format($permille / 10, 1, '.', '') . ($withUnit ? '&nbsp;%' : '');
        }

        return '';
    }

    private readonly TranslatorInterface $translator;

    /**
     * @param int $Permille [%o]
     */
    public function __construct(
        protected int $Permille = 0,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
    }

    public function label(): string
    {
        return $this->translator->trans('Vertical ratio');
    }

    public function unit(): string
    {
        return '%';
    }

    public function set(mixed $permille): self
    {
        $this->Permille = (int) $permille;

        return $this;
    }

    /**
     * @param float $percent [%]
     */
    public function setPercent(float $percent): self
    {
        $this->Permille = (int) round(10 * $percent);

        return $this;
    }

    /**
     * @return int [%o]
     */
    public function value(): int
    {
        return $this->Permille;
    }

    /**
     * @return float [%]
     */
    public function inPercent(): float
    {
        return $this->Permille / 10;
    }

    public function string(bool $withUnit = true): string
    {
        return self::format($this->Permille, $withUnit);
    }
}
