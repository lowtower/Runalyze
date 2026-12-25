<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\WeatherForecast;

/**
 * Reads the values of a provider's response. Missing values, other types and impossible numbers are unknown.
 */
final readonly class WeatherValues
{
    /**
     * @var array<array-key, mixed>
     */
    private array $values;

    public function __construct(mixed $values)
    {
        $this->values = is_array($values) ? $values : [];
    }

    public function section(string|int $key): self
    {
        return new self($this->values[$key] ?? null);
    }

    public function number(string|int $key, float $minimum, float $maximum): ?float
    {
        $value = $this->values[$key] ?? null;

        if (! is_numeric($value) || $value < $minimum || $value > $maximum) {
            return null;
        }

        return (float) $value;
    }

    public function text(string|int $key): ?string
    {
        $value = $this->values[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * @param float $zeroCelsius value that equals 0 °C
     * @return ?int [°C]
     */
    public function temperature(string $key, float $zeroCelsius = 0.0): ?int
    {
        $temperature = $this->number($key, $zeroCelsius - 100, $zeroCelsius + 70);

        return $temperature === null ? null : (int) round($temperature - $zeroCelsius);
    }

    /**
     * @return ?int [%]
     */
    public function humidity(string $key): ?int
    {
        return $this->integer($key, 0, 100);
    }

    /**
     * @return ?int [hPa]
     */
    public function airPressure(string $key): ?int
    {
        return $this->integer($key, 500, 1100);
    }

    /**
     * @param float $factor factor to km/h
     * @return ?float [km/h]
     */
    public function windSpeed(string $key, float $factor = 1.0): ?float
    {
        $speed = $this->number($key, 0, 250 / $factor);

        return $speed === null ? null : $speed * $factor;
    }

    /**
     * @return ?int [°]
     */
    public function windDirection(string $key): ?int
    {
        $direction = $this->integer($key, 0, 360);

        return $direction === null ? null : $direction % 360;
    }

    public function integer(string|int $key, int $minimum, int $maximum): ?int
    {
        $value = $this->number($key, $minimum, $maximum);

        return $value === null ? null : (int) round($value);
    }
}
