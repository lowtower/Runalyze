<?php

/**
 * This file contains class::Weather
 * @package Runalyze\Data
 */

namespace Runalyze\Data;

use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Temperature;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\TemperatureUnit;
use Runalyze\Data\Weather\Condition;
use Runalyze\Data\Weather\Humidity;
use Runalyze\Data\Weather\Pressure;
use Runalyze\Data\Weather\Sources;
use Runalyze\Data\Weather\WindDegree;
use Runalyze\Data\Weather\WindSpeed;
use Runalyze\Profile\Weather\WeatherConditionProfile;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @author Hannes Christiansen
 * @package Runalyze\Data
 */
class Weather
{
    /**
     * Enum for weather source
     * @see \Runalyze\Data\Weather\Sources
     */
    protected ?int $SourceId = null;

    private readonly TranslatorInterface $translator;

    public function __construct(
        /**
         * Temperature
         */
        protected Temperature $Temperature,
        /**
         * Condition
         */
        protected Condition $Condition,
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
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
    }

    /**
     * Clone object
     */
    public function __clone()
    {
        $this->Temperature = clone $this->Temperature;
        $this->Condition = clone $this->Condition;
        $this->WindSpeed = clone $this->WindSpeed;
        $this->WindDegree = clone $this->WindDegree;
        $this->Humidity = clone $this->Humidity;
        $this->Pressure = clone $this->Pressure;
    }

    public function withUnits(TemperatureUnit $temperatureUnit, DistanceUnitSystem $distanceUnitSystem): self
    {
        $weather = clone $this;
        $weather->Temperature = new Temperature($this->translator, $this->Temperature->value(), $temperatureUnit);
        $weather->WindSpeed = new WindSpeed($this->WindSpeed->value(), $distanceUnitSystem, $this->translator);

        return $weather;
    }

    /**
     * @throws \InvalidArgumentException
     */
    public function setSource(?int $sourceId): void
    {
        if ($sourceId !== null && ! Sources::isValidValue($sourceId)) {
            throw new \InvalidArgumentException('Provided source must be null or defined in sources enum.');
        }

        $this->SourceId = $sourceId;
    }

    public function temperature(): Temperature
    {
        return $this->Temperature;
    }

    public function condition(): Condition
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

    /**
     * @see \Runalyze\Data\Weather\Sources
     */
    public function source(): ?int
    {
        if ($this->isEmpty()) {
            $this->SourceId = null;
        }

        return $this->SourceId;
    }

    public function sourceAsString(): string
    {
        if ($this->sourceIsKnown()) {
            return Sources::stringFor($this->SourceId, $this->translator);
        }

        return '';
    }

    public function sourceIsKnown(): bool
    {
        return $this->SourceId !== null;
    }

    /**
     * Complete string for the weather conditions with icon, name and temperature.
     */
    public function fullString(bool $isNight = false): string
    {
        $icon = $this->Condition->icon();

        if ($isNight) {
            $icon->setAsNight();
        }

        return $icon->code() . ' ' . $this->Condition->string() . ' ' . $this->translator->trans('at') . ' ' . $this->Temperature->string();
    }

    /**
     * Is the weather-data empty?
     */
    public function isEmpty(): bool
    {
        return
            $this->Temperature->isEmpty()
            && $this->Condition->isUnknown()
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
        $this->Condition->set(WeatherConditionProfile::UNKNOWN);
        $this->WindSpeed->set(null);
        $this->WindDegree->set(null);
        $this->Humidity->set(null);
        $this->Pressure->set(null);
    }
}
