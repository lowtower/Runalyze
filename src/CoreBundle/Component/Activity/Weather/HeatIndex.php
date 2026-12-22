<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Weather;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Temperature;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\ValueInterface;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather;
use Symfony\Contracts\Translation\TranslatorInterface;

class HeatIndex implements ValueInterface
{
    protected Temperature $HeatIndexTemperature;

    public function __construct(
        private readonly TranslatorInterface $translator,
        ?Temperature $temperature = null,
        ?Humidity $humidity = null
    ) {
        if ($temperature instanceof Temperature && $humidity instanceof Humidity) {
            $this->setFrom($temperature, $humidity);
        } else {
            $this->setUnknown();
        }
    }

    /**
     * @param null|float|Temperature $heatIndex floats are treated as temperature in config's unit
     *
     * @throws InvalidArgumentException
     */
    public function set(mixed $heatIndex): self
    {
        if ($heatIndex === null) {
            $this->setUnknown();
        } elseif ($heatIndex instanceof Temperature) {
            $this->HeatIndexTemperature = clone $heatIndex;
        } elseif (is_numeric($heatIndex)) {
            $this->HeatIndexTemperature = new Temperature($this->translator, (float) $heatIndex);
        } else {
            throw new InvalidArgumentException("Can't handle given argument, must be null, numerical or an instance of Temperature.");
        }

        return $this;
    }

    public function setFromWeather(Weather $weather): void
    {
        $this->setFrom($weather->temperature(), $weather->humidity());
    }

    public function setFrom(Temperature $temperature, Humidity $humidity): void
    {
        $this->HeatIndexTemperature = clone $temperature;

        $fahrenheit = $temperature->fahrenheit();

        if ($fahrenheit !== null && ! $humidity->isUnknown()) {
            $this->HeatIndexTemperature->setFahrenheit(
                $this->calculateHeatIndexFor($fahrenheit, (int) $humidity->value())
            );
        } else {
            $this->HeatIndexTemperature->set(null);
        }
    }

    public function setUnknown(): void
    {
        $this->HeatIndexTemperature = new Temperature($this->translator);
    }

    /**
     * Calculate heat index
     *
     * Rothfusz regression is used in general, Steadman's simpler formula for
     * temperatures below 80°F.
     *
     * @see http://www.wpc.ncep.noaa.gov/html/heatindex_equation.shtml
     *
     * @param float $temperatureInFahrenheit [°F]
     * @param int $humidity [0 .. 100]
     * @return float [°F]
     */
    protected function calculateHeatIndexFor(float $temperatureInFahrenheit, int $humidity): float
    {
        $t = $temperatureInFahrenheit;
        $h = $humidity;

        if ($t < 80) {
            return 1.1 * $t - 10.3 + 0.047 * $h;
        }

        return -42.379
            + (2.04901523 * $t)
            + (10.14333127 * $h)
            + (-0.22475541 * $t * $h)
            + (-0.00683783 * $t * $t)
            + (-0.05481717 * $h * $h)
            + (0.00122874 * $t * $t * $h)
            + (0.00085282 * $t * $h * $h)
            + (-0.00000199 * $t * $t * $h * $h);
    }

    public function label(): string
    {
        return $this->translator->trans('Heat index');
    }

    /**
     * @return null|float [°C|°F|K] temperature unit depends on original object
     */
    public function value(): ?float
    {
        return $this->HeatIndexTemperature->valueInPreferredUnit();
    }

    public function isUnknown(): bool
    {
        return $this->HeatIndexTemperature->isEmpty();
    }

    public function unit(): string
    {
        return $this->HeatIndexTemperature->unit();
    }

    public function string(bool $withUnit = true): string
    {
        return $this->HeatIndexTemperature->string($withUnit);
    }

    /**
     * @codeCoverageIgnore
     */
    public function getEffectOfHeatIndex(): string
    {
        $fahrenheit = $this->HeatIndexTemperature->fahrenheit();

        return $fahrenheit === null ? '' : HeatIndexEffect::label(HeatIndexEffect::levelFor($fahrenheit), $this->translator);
    }

    /**
     * @codeCoverageIgnore
     */
    public function getIcon(): string
    {
        $fahrenheit = $this->HeatIndexTemperature->fahrenheit();

        return $fahrenheit === null ? '' : HeatIndexEffect::icon(HeatIndexEffect::levelFor($fahrenheit), $this->translator);
    }
}
