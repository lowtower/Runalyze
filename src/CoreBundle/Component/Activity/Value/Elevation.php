<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Value;

use Runalyze\Activity\ValueInterface;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @author Hannes Christiansen
 */
class Elevation implements ValueInterface
{
    protected float $value;

    /**
     * Value in m
     */
    protected int $Meter;

    protected DistanceUnitSystem $UnitSystem;

    public static function format(?float $meter, bool $withUnit = true, ?DistanceUnitSystem $unitSystem = null): string
    {
        $meter ??= 0.0;

        if ($unitSystem?->isImperial()) {
            return self::formatValue(self::feetFromMeter($meter), DistanceUnitSystem::FEET, $withUnit);
        }

        return self::formatValue((int) round($meter), DistanceUnitSystem::METER, $withUnit);
    }

    public function __construct(
        private readonly TranslatorInterface $translator,
        ?float $value = 0.0,
        ?DistanceUnitSystem $unitSystem = null
    ) {
        $this->set($value ?? 0.0);
        $this->UnitSystem = $unitSystem ?? new DistanceUnitSystem($this->translator);
    }

    public function label(): string
    {
        return $this->translator->trans('Elevation');
    }

    public function unit(): string
    {
        return $this->UnitSystem->elevationUnit();
    }

    public function set(mixed $value): self
    {
        $this->value = (float) $value;
        $this->Meter = (int) round($this->value);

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
        return self::feetFromMeter($this->value);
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
        return self::formatValue($this->Meter, DistanceUnitSystem::METER, $withUnit);
    }

    public function stringFeet(bool $withUnit = true): string
    {
        return self::formatValue($this->feet(), DistanceUnitSystem::FEET, $withUnit);
    }

    private static function feetFromMeter(float $meter): int
    {
        return (int) round($meter * DistanceUnitSystem::FEET_MULTIPLIER / 1000);
    }

    private static function formatValue(int $value, string $unit, bool $withUnit): string
    {
        return number_format($value, 0, '', '.') . ($withUnit ? '&nbsp;' . $unit : '');
    }
}
