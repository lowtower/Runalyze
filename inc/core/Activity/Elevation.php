<?php

namespace Runalyze\Activity;

use Runalyze\Configuration;
use Runalyze\Parameter\Application\DistanceUnitSystem;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @author Hannes Christiansen
 * @package Runalyze\Activity
 */
class Elevation implements ValueInterface
{
    protected float $value;

    /**
     * Value in m
     */
    protected int $Meter;

    protected DistanceUnitSystem $UnitSystem;

    public static function format(?int $meter, bool $withUnit = true): string
    {
        $meter ??= 0;
        return new self($meter)->string($withUnit);
    }

    private readonly TranslatorInterface $translator;

    public function __construct(
        ?float $value = 0.0,
        ?DistanceUnitSystem $unitSystem = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        $this->set($value ?? 0.0);
        $this->UnitSystem = $unitSystem ?? Configuration::General($this->translator)->distanceUnitSystem();
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('Elevation');
    }

    public function unit(): string
    {
        if ($this->UnitSystem->isImperial()) {
            return DistanceUnitSystem::FEET;
        }

        return DistanceUnitSystem::METER;
    }

    public function set(mixed $value): self
    {
        $this->value = (float) $value;
        $this->Meter = (int) round((float) $value);

        return $this;
    }

    public function setFeet(float $feet): self
    {
        $this->set($feet / DistanceUnitSystem::FEET_MULTIPLIER * 1000);

        return $this;
    }

    public function setInPreferredUnit(float $elevation): self
    {
        if ($this->UnitSystem->isImperial()) {
            $this->setFeet($elevation);
        } else {
            $this->set($elevation);
        }

        return $this;
    }

    /**
     * @return float [m]
     */
    public function value(): float
    {
        return $this->value;
    }

    public function meter(): int
    {
        return $this->Meter;
    }

    public function feet(): int
    {
        return (int) round($this->value * DistanceUnitSystem::FEET_MULTIPLIER / 1000);
    }

    public function valueInPreferredUnit(): int
    {
        if ($this->UnitSystem->isImperial()) {
            return $this->feet();
        }

        return $this->meter();
    }

    public function string(bool $withUnit = true): string
    {
        if ($this->UnitSystem->isImperial()) {
            return $this->stringFeet($withUnit);
        }

        return $this->stringMeter($withUnit);
    }

    public function stringMeter(bool $withUnit = true): string
    {
        return number_format($this->Meter, 0, '', '.') . ($withUnit ? '&nbsp;' . DistanceUnitSystem::METER : '');
    }

    public function stringFeet(bool $withUnit = true): string
    {
        return number_format($this->feet(), 0, '', '.') . ($withUnit ? '&nbsp;' . DistanceUnitSystem::FEET : '');
    }
}
