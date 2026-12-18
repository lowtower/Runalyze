<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Value;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\TemperatureUnit;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @author Hannes Christiansen <hannes@runalyze.de>
 * @author Michael Pohl <michael@runalyze.de>
 */
class Temperature implements ValueInterface
{
    public static int $DefaultDecimals = 0;

    /**
     * Temperature [°C]
     */
    protected ?float $Temperature = null;

    protected TemperatureUnit $PreferredUnit;

    /**
     * @param float|null $temperature [°C]
     */
    public static function format(
        ?float $temperature,
        bool $withUnit = true,
        int|bool $decimals = false,
        ?TemperatureUnit $preferredUnit = null
    ): string {
        if ($temperature === null) {
            return '';
        }

        $celsius = round($temperature, 2);

        return $preferredUnit?->isFahrenheit()
            ? self::formatValue(self::toFahrenheit($celsius), TemperatureUnit::FAHRENHEIT, $withUnit, $decimals)
            : self::formatValue($celsius, TemperatureUnit::CELSIUS, $withUnit, $decimals);
    }

    /**
     * @param float|null $temperature [°C]
     */
    public function __construct(
        private readonly TranslatorInterface $translator,
        ?float $temperature = null,
        ?TemperatureUnit $preferredUnit = null
    ) {
        $this->PreferredUnit = $preferredUnit ?? new TemperatureUnit($this->translator);

        $this->set($temperature);
    }

    public function label(): string
    {
        return $this->translator->trans('Temperature');
    }

    public function unit(): string
    {
        return $this->PreferredUnit->unit();
    }

    /**
     * @param float|string|null $temperature [°C]
     */
    public function set(mixed $temperature): self
    {
        if ($temperature === null || $temperature === '') {
            $this->Temperature = null;
        } else {
            $this->Temperature = round((float) str_replace(',', '.', (string) $temperature), 2);
        }

        return $this;
    }

    /**
     * @param float|string|null $temperature [°F]
     */
    public function setFahrenheit(float|string|null $temperature): self
    {
        if ($temperature === null || $temperature === '') {
            $this->Temperature = null;
        } else {
            $this->Temperature = round(((float) str_replace(',', '.', (string) $temperature) - 32) / 1.8, 2);
        }

        return $this;
    }

    /**
     * @param float|string|null $temperature [mixed unit]
     */
    public function setInPreferredUnit(float|string|null $temperature): self
    {
        if ($this->PreferredUnit->isFahrenheit()) {
            $this->setFahrenheit($temperature);
        } else {
            $this->set($temperature);
        }

        return $this;
    }

    public function string(bool $withUnit = true, int|bool $decimals = false): string
    {
        if ($this->PreferredUnit->isFahrenheit()) {
            return $this->stringFahrenheit($withUnit, $decimals);
        }

        return $this->stringCelsius($withUnit, $decimals);
    }

    /**
     * @return float|null [°C]
     */
    public function value(): ?float
    {
        return $this->Temperature;
    }

    /**
     * @return float|null [°C]
     */
    public function celsius(): ?float
    {
        return $this->Temperature;
    }

    /**
     * @return float|null [°F]
     */
    public function fahrenheit(): ?float
    {
        if ($this->isEmpty()) {
            return null;
        }

        return self::toFahrenheit($this->Temperature);
    }

    private static function toFahrenheit(float $celsius): float
    {
        return $celsius * 1.8 + 32;
    }

    public function isEmpty(): bool
    {
        return $this->Temperature === null;
    }

    /**
     * @return float|null [mixed unit]
     */
    public function valueInPreferredUnit(): ?float
    {
        if ($this->PreferredUnit->isFahrenheit()) {
            return $this->fahrenheit();
        }

        return $this->celsius();
    }

    public function stringCelsius(bool $withUnit = true, int|bool $decimals = false): string
    {
        return self::formatValue($this->Temperature, TemperatureUnit::CELSIUS, $withUnit, $decimals);
    }

    public function stringFahrenheit(bool $withUnit = true, int|bool $decimals = false): string
    {
        return self::formatValue($this->fahrenheit(), TemperatureUnit::FAHRENHEIT, $withUnit, $decimals);
    }

    private static function formatValue(?float $value, string $unit, bool $withUnit, int|bool $decimals): string
    {
        if ($value === null) {
            return '';
        }

        $precision = $decimals === false ? self::$DefaultDecimals : (int) $decimals;

        return number_format($value, $precision, '.', '') . ($withUnit ? '&nbsp;' . $unit : '');
    }
}
