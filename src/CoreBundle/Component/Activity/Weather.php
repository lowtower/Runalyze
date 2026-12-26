<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Temperature;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\Humidity;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\Pressure;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherCondition;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherSource;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WindDegree;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WindSpeed;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\TemperatureUnit;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @author Hannes Christiansen
 */
class Weather
{
    protected ?WeatherSource $source = null;

    public function __construct(
        /**
         * Temperature
         */
        protected Temperature $Temperature,
        /**
         * Condition
         */
        protected WeatherCondition $Condition,
        /**
         * WindSpeed
         */
        protected WindSpeed $WindSpeed,
        /**
         * WindDegree
         */
        protected WindDegree $WindDegree,
        /**
         * Humidity
         */
        protected Humidity $Humidity,
        /**
         * Pressure
         */
        protected Pressure $Pressure,
        private readonly TranslatorInterface $translator
    ) {}

    /**
     * Clone object
     */
    public function __clone()
    {
        $this->Temperature = clone $this->Temperature;
        $this->WindSpeed = clone $this->WindSpeed;
        $this->WindDegree = clone $this->WindDegree;
        $this->Humidity = clone $this->Humidity;
        $this->Pressure = clone $this->Pressure;
    }

    public function withUnits(TemperatureUnit $temperatureUnit, DistanceUnitSystem $distanceUnitSystem): self
    {
        $weather = clone $this;
        $weather->Temperature = new Temperature($this->translator, $this->Temperature->value(), $temperatureUnit);
        $weather->WindSpeed = new WindSpeed($this->translator, $this->WindSpeed->value(), $distanceUnitSystem);

        return $weather;
    }

    public function setSource(?WeatherSource $source): void
    {
        $this->source = $source;
    }

    public function temperature(): Temperature
    {
        return $this->Temperature;
    }

    public function condition(): WeatherCondition
    {
        return $this->Condition;
    }

    public function windSpeed(): WindSpeed
    {
        return $this->WindSpeed;
    }

    public function windDegree(): WindDegree
    {
        return $this->WindDegree;
    }

    public function humidity(): Humidity
    {
        return $this->Humidity;
    }

    public function pressure(): Pressure
    {
        return $this->Pressure;
    }

    public function source(): ?WeatherSource
    {
        if ($this->isEmpty()) {
            $this->source = null;
        }

        return $this->source;
    }

    public function sourceAsString(): string
    {
        return $this->source?->getAttribution($this->translator) ?? '';
    }

    public function sourceIsKnown(): bool
    {
        return $this->source instanceof WeatherSource;
    }

    /**
     * Complete string for the weather conditions with icon, name and temperature.
     */
    public function fullString(bool $isNight = false): string
    {
        return $this->Condition->icon($isNight) . ' ' . $this->Condition->trans($this->translator) . ' ' . $this->translator->trans('at') . ' ' . $this->Temperature->string();
    }

    /**
     * Is the weather-data empty?
     */
    public function isEmpty(): bool
    {
        return
            $this->Temperature->isEmpty()
            && $this->Condition === WeatherCondition::Unknown
            && $this->WindSpeed->isUnknown()
            && $this->WindDegree->isUnknown()
            && $this->Humidity->isUnknown()
            && $this->Pressure->isUnknown()
        ;
    }

    /**
     * Clear weather
     */
    public function clear(): void
    {
        $this->Temperature->set(null);
        $this->Condition = WeatherCondition::Unknown;
        $this->WindSpeed->set(null);
        $this->WindDegree->set(null);
        $this->Humidity->set(null);
        $this->Pressure->set(null);
    }
}
