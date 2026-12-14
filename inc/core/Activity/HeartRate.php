<?php

/**
 * This file contains class::HeartRate
 * @package Runalyze\Activity
 */

namespace Runalyze\Activity;

use Runalyze\Athlete;
use Runalyze\Configuration;
use Runalyze\Parameter\Application\HeartRateUnit;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @author Hannes Christiansen
 * @package Runalyze\Activity
 */
class HeartRate
{
    /**
     * Value [bpm]
     */
    protected ?float $value;

    protected HeartRateUnit $PreferredUnit;

    private readonly TranslatorInterface $translator;

    public function __construct(
        ?float $value,
        protected ?Athlete $Athlete = null,
        ?TranslatorInterface $translator = null,
        ?HeartRateUnit $preferredUnit = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        $this->setBPM($value);
        $this->PreferredUnit = $preferredUnit ?? Configuration::General($this->translator)->heartRateUnit();
    }

    public function setBPM(?float $value): void
    {
        $this->value = $value;
    }

    public function string(): string
    {
        if ($this->PreferredUnit->isHRreserve() && $this->canShowInHRrest()) {
            return $this->asHRrest();
        }

        if (! $this->PreferredUnit->isBPM() && $this->canShowInHRmax()) {
            return $this->asHRmax();
        }

        return $this->asBPM();
    }

    public function asBPM(): string
    {
        return $this->inBPM() . '&nbsp;bpm';
    }

    /**
     * As [%HRmax]
     * Check first 'canShowInHRmax'!
     */
    public function asHRmax(): string
    {
        return $this->inHRmax() . '&nbsp;%';
    }

    /**
     * As [%HRrest]
     * Check first 'canShowInHRrest'!
     */
    public function asHRrest(): string
    {
        return $this->inHRrest() . '&nbsp;%';
    }

    /**
     * Value in [bpm]
     */
    public function inBPM(): ?int
    {
        return $this->value !== null ? (int) round($this->value) : null;
    }

    /**
     * Value in [%HRmax]
     */
    public function inHRmax(): ?float
    {
        $maximum = $this->getHRmax();

        return $this->value !== null && $maximum !== null && $maximum > 0 ? round(100 * $this->value / $maximum) : null;
    }

    /**
     * Value in [%HRrest]
     */
    public function inHRrest(): ?float
    {
        $maximum = $this->getHRmax();
        $resting = $this->getHRrest();

        if ($this->value === null || $maximum === null || $resting === null || $resting <= 0 || $resting >= $maximum) {
            return null;
        }

        return round(100 * ($this->value - $resting) / ($maximum - $resting));
    }

    /**
     * Value in [%] depending on preferred unit
     */
    public function inPercent(): ?float
    {
        if ($this->PreferredUnit->isHRreserve() && $this->canShowInHRrest()) {
            return $this->inHRrest();
        }

        return $this->inHRmax();
    }

    public function canShowInHRmax(): bool
    {
        $maximum = $this->getHRmax();

        return $maximum !== null && $maximum > 0;
    }

    public function canShowInHRrest(): bool
    {
        $maximum = $this->getHRmax();
        $resting = $this->getHRrest();

        return $maximum !== null && $resting !== null && $resting > 0 && $resting < $maximum;
    }

    public function getHRmax(): ?int
    {
        return $this->knowsAthlete() ? $this->Athlete->maximalHR() : null;
    }

    public function getHRrest(): ?int
    {
        return $this->knowsAthlete() ? $this->Athlete->restingHR() : null;
    }

    protected function knowsAthlete(): bool
    {
        return $this->Athlete instanceof Athlete;
    }
}
