<?php

/**
 * This file contains class::WindSpeed
 * @package Runalyze\Data\Weather
 */

namespace Runalyze\Data\Weather;

use Runalyze\Activity\ValueInterface;
use Runalyze\Configuration;
use Runalyze\Metrics\Velocity\Unit\KilometerPerHour;
use Runalyze\Metrics\Velocity\Unit\MilesPerHour;
use Runalyze\Parameter\Application\DistanceUnitSystem;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Wind Speed
 *
 * @author Hannes Christiansen
 * @author Michael Pohl
 * @package Runalyze\Data\Weather
 */
class WindSpeed implements ValueInterface
{
    /**
     * Wind Speed
     * @var float|null [km/h]
     */
    protected ?float $KilometerPerHour = null;

    protected DistanceUnitSystem $UnitSystem;

    private readonly TranslatorInterface $translator;

    /**
     * Wind speed
     * @param float|null $kilometerPerHour [km/h]
     */
    public function __construct(
        ?float $kilometerPerHour = null,
        ?DistanceUnitSystem $unitSystem = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        $this->set($kilometerPerHour);
        $this->UnitSystem = ($unitSystem instanceof \Runalyze\Parameter\Application\DistanceUnitSystem) ? $unitSystem : Configuration::General($this->translator)->distanceUnitSystem();
    }

    /**
     * @return float [mixed unit]
     */
    public function valueInPreferredUnit(): float
    {
        if ($this->UnitSystem->isImperial()) {
            return $this->inMilesPerHour();
        }

        return $this->KilometerPerHour;
    }

    /**
     * Label for value
     */
    public function label(): string
    {
        return $this->translator->trans('Wind Speed');
    }

    /**
     * Set wind speed in internal unit
     * @param float|null $kilometerPerHour [km/h]
     * @return \Runalyze\Data\Weather\WindSpeed $this-reference
     */
    public function set($kilometerPerHour): self
    {
        $this->KilometerPerHour = $kilometerPerHour;

        return $this;
    }

    /**
     * Set wind speed in km/h
     * @param float $kilometerPerHour [km/h]
     * @return \Runalyze\Data\Weather\WindSpeed $this-reference
     */
    public function setKilometerPerHour(?float $kilometerPerHour): self
    {
        return $this->set($kilometerPerHour);
    }

    /**
     * Set wind speed in m/s
     * @param float $meterPerSecond [m/s]
     * @return \Runalyze\Data\Weather\WindSpeed $this-reference
     */
    public function setMeterPerSecond(?float $meterPerSecond): self
    {
        $this->KilometerPerHour = $meterPerSecond * 3.6;

        return $this;
    }

    /**
     * Set wind speed in mph
     * @param float $milesPerHour [mph]
     * @return \Runalyze\Data\Weather\WindSpeed $this-reference
     */
    public function setMilesPerHour(?float $milesPerHour): self
    {
        $this->KilometerPerHour = $milesPerHour / DistanceUnitSystem::MILE_MULTIPLIER;

        return $this;
    }

    /**
     * @param float $windspeed [mixed unit]
     * @return \Runalyze\Data\Weather\WindSpeed $this-reference
     */
    public function setInPreferredUnit(?float $windspeed): self
    {
        if ($this->UnitSystem->isImperial()) {
            $this->setMilesPerHour($windspeed);
        } else {
            $this->set($windspeed);
        }

        return $this;
    }

    /**
     * Wind Speed is unknown?
     */
    public function isUnknown(): bool
    {
        return $this->KilometerPerHour === null;
    }

    /**
     * @return null|float [km/h]
     */
    public function value(): ?float
    {
        return $this->KilometerPerHour;
    }

    /**
     * Wind speed in miles per hour
     * @return null|float [km/h]
     */
    public function inKilometerPerHour(): ?float
    {
        return $this->KilometerPerHour;
    }

    /**
     * Wind speed in miles per hour
     * @return null|float [mph]
     */
    public function inMilesPerHour(): ?float
    {
        return $this->KilometerPerHour * DistanceUnitSystem::MILE_MULTIPLIER;
    }

    public function unit(): string
    {
        if ($this->UnitSystem->isImperial()) {
            return new MilesPerHour()->getUnit();
        }

        return new KilometerPerHour()->getUnit();
    }

    public function string(bool $withUnit = true, $decimals = 0): string
    {
        if ($this->isUnknown()) {
            return '';
        }

        return number_format($this->valueInPreferredUnit(), $decimals) . ($withUnit ? '&nbsp;' . $this->unit() : '');
    }
}
