<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Value;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @author Hannes Christiansen <hannes@runalyze.de>
 * @author Michael Pohl <michael@runalyze.de>
 */
class Distance implements ValueInterface
{
    public static string $DecimalSeparator = ',';

    public static string $ThousandsSeparator = '.';

    /**
     * Default number of decimals
     * **If you change this, also change the test src/CoreBundle/Form/Type/DistanceType.php**
     */
    public static int $DefaultDecimals = 3;

    /**
     * For the split overview table use precision 2 for better "overview".
     */
    public static int $DefaultDecimalsSplitTable = 2;

    protected float $Kilometer;

    protected DistanceUnitSystem $UnitSystem;

    public function __construct(
        private readonly TranslatorInterface $translator,
        ?float $Kilometer = 0.0,
        ?DistanceUnitSystem $unitSystem = null
    ) {
        $this->Kilometer = $Kilometer ?? 0.0;
        $this->UnitSystem = $unitSystem ?? new DistanceUnitSystem($this->translator);
    }

    public static function format(
        float $km,
        bool $withUnit = true,
        int|bool $decimals = false,
        ?DistanceUnitSystem $unitSystem = null
    ): string {
        if ($unitSystem?->isImperial()) {
            return self::formatMiles($km, $withUnit, $decimals);
        }

        return self::formatKilometers($km, $withUnit, $decimals);
    }

    public function label(): string
    {
        return $this->translator->trans('Distance');
    }

    /**
     * Set distance
     * @param mixed $km [km]
     */
    public function set(mixed $km): self
    {
        $this->Kilometer = (float) str_replace(',', '.', (string) $km);

        return $this;
    }

    /**
     * Set distance in miles
     * @param float $miles [mi]
     */
    public function setMiles(float $miles): self
    {
        $this->Kilometer = $miles / DistanceUnitSystem::MILE_MULTIPLIER;
        return $this;
    }

    /**
     * @param float $distance [mixed unit]
     */
    public function setInPreferredUnit(float $distance): self
    {
        if ($this->UnitSystem->isImperial()) {
            $this->setMiles($distance);
        } else {
            $this->set($distance);
        }

        return $this;
    }

    /**
     * Get distance
     * @return float [km]
     */
    public function value(): float
    {
        return $this->Kilometer;
    }

    /**
     * @return float [km]
     */
    public function kilometer(): float
    {
        return $this->Kilometer;
    }

    /**
     * @return int [m]
     */
    public function meter(): int
    {
        return (int) round($this->Kilometer * 1000);
    }

    public function miles(): float
    {
        return $this->Kilometer * DistanceUnitSystem::MILE_MULTIPLIER;
    }

    public function yards(): int
    {
        return (int) round($this->Kilometer * DistanceUnitSystem::YARD_MULTIPLIER);
    }

    /**
     * @return int [feet]
     */
    public function feet(): int
    {
        return (int) round($this->Kilometer * DistanceUnitSystem::FEET_MULTIPLIER);
    }

    public function unit(): string
    {
        if ($this->UnitSystem->isImperial()) {
            return DistanceUnitSystem::MILES;
        }

        return DistanceUnitSystem::KM;
    }

    /**
     * @return float [mixed unit]
     */
    public function valueInPreferredUnit(): float
    {
        if ($this->UnitSystem->isImperial()) {
            return $this->miles();
        }

        return $this->kilometer();
    }

    /**
     * Format distance as string
     */
    public function string(bool $withUnit = true, int|bool $decimals = false): string
    {
        if ($this->UnitSystem->isImperial()) {
            return $this->stringMiles($withUnit, $decimals);
        }

        return $this->stringKilometer($withUnit, $decimals);
    }

    /**
     * Format distance with auto detection for track distances shown in meter
     */
    public function stringAuto(bool $withUnit = true, int|bool $decimals = false): string
    {
        if ($this->Kilometer <= 1.0 || $this->Kilometer === 1.5 || $this->Kilometer === 3.0) {
            return $this->stringMeter($withUnit);
        }

        if ($this->Kilometer === 5.0 || $this->Kilometer === 10.0) {
            return $this->stringKilometer($withUnit, $decimals);
        }

        return $this->string($withUnit, $decimals);
    }

    /**
     * String: as kilometer
     * @return string with unit
     */
    public function stringKilometer(bool $withUnit = true, int|bool $decimals = false): string
    {
        return self::formatKilometers($this->Kilometer, $withUnit, $decimals);
    }

    private static function formatKilometers(float $km, bool $withUnit, int|bool $decimals): string
    {
        if ($decimals === false) {
            $decimals = self::$DefaultDecimals;
        }

        return number_format($km, (int) $decimals, self::$DecimalSeparator, self::$ThousandsSeparator) . ($withUnit ? '&nbsp;' . DistanceUnitSystem::KM : '');
    }

    /**
     * String: as meter
     * @return string with unit
     */
    public function stringMeter(bool $withUnit = true): string
    {
        return number_format($this->Kilometer * 1000, 0, '', '.') . ($withUnit ? DistanceUnitSystem::METER : '');
    }

    /**
     * String: as feet
     * @return string with unit
     */
    public function stringFeet(bool $withUnit = true): string
    {
        return number_format($this->Kilometer * DistanceUnitSystem::FEET_MULTIPLIER, 0, '', '.') . ($withUnit ? '&nbsp;' . DistanceUnitSystem::FEET : '');
    }

    /**
     * String: as yards
     * @return string with unit
     */
    public function stringYards(bool $withUnit = true): string
    {
        return number_format($this->Kilometer * DistanceUnitSystem::YARD_MULTIPLIER, 0, '', '.') . ($withUnit ? '&nbsp;' . DistanceUnitSystem::YARDS : '');
    }

    /**
     * String: as miles
     * @return string with unit
     */
    public function stringMiles(bool $withUnit = true, int|bool $decimals = false): string
    {
        return self::formatMiles($this->Kilometer, $withUnit, $decimals);
    }

    private static function formatMiles(float $km, bool $withUnit, int|bool $decimals): string
    {
        if ($decimals === false) {
            $decimals = self::$DefaultDecimals;
        }

        return number_format($km * DistanceUnitSystem::MILE_MULTIPLIER, (int) $decimals, '.', ',') . ($withUnit ? '&nbsp;' . DistanceUnitSystem::MILES : '');
    }

    /**
     * Multiply distance
     */
    public function multiply(float $factor): self
    {
        $this->Kilometer *= $factor;

        return $this;
    }

    /**
     * Add another distance
     */
    public function add(self $object): self
    {
        $this->Kilometer += $object->kilometer();

        return $this;
    }

    /**
     * Subtract another distance
     */
    public function subtract(self $object): self
    {
        $this->Kilometer -= $object->kilometer();

        return $this;
    }

    /**
     * Is distance negative?
     */
    public function isNegative(): bool
    {
        return $this->Kilometer < 0;
    }

    /**
     * Is distance zero?
     */
    public function isZero(): bool
    {
        return $this->Kilometer == 0;
    }
}
