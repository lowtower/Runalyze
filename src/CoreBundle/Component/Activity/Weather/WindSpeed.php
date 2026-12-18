<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Weather;

use Runalyze\Bundle\CoreBundle\Component\Activity\Value\ValueInterface;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Metrics\Velocity\Unit\KilometerPerHour;
use Runalyze\Metrics\Velocity\Unit\MilesPerHour;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Wind Speed
 *
 * @author Hannes Christiansen
 * @author Michael Pohl
 */
class WindSpeed implements ValueInterface
{
    /**
     * Wind Speed
     * @var float|null [km/h]
     */
    protected ?float $KilometerPerHour = null;

    protected DistanceUnitSystem $UnitSystem;

    /**
     * Wind speed
     * @param float|null $kilometerPerHour [km/h]
     */
    public function __construct(
        private readonly TranslatorInterface $translator,
        ?float $kilometerPerHour = null,
        ?DistanceUnitSystem $unitSystem = null
    ) {
        $this->set($kilometerPerHour);
        $this->UnitSystem = $unitSystem ?? new DistanceUnitSystem($this->translator);
    }

    /**
     * @return float [mixed unit]
     */
    public function valueInPreferredUnit(): ?float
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
     */
    public function set(mixed $kilometerPerHour): self
    {
        $this->KilometerPerHour = $kilometerPerHour === null ? null : (float) $kilometerPerHour;

        return $this;
    }

    /**
     * Set wind speed in km/h
     * @param float $kilometerPerHour [km/h]
     */
    public function setKilometerPerHour(?float $kilometerPerHour): self
    {
        return $this->set($kilometerPerHour);
    }

    /**
     * Set wind speed in m/s
     * @param float $meterPerSecond [m/s]
     */
    public function setMeterPerSecond(?float $meterPerSecond): self
    {
        $this->KilometerPerHour = $meterPerSecond === null ? null : $meterPerSecond * 3.6;

        return $this;
    }

    /**
     * Set wind speed in mph
     * @param float $milesPerHour [mph]
     */
    public function setMilesPerHour(?float $milesPerHour): self
    {
        $this->KilometerPerHour = $milesPerHour === null ? null : $milesPerHour / DistanceUnitSystem::MILE_MULTIPLIER;

        return $this;
    }

    /**
     * @param float $windspeed [mixed unit]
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
     * Wind speed in kilometers per hour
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
        return $this->KilometerPerHour === null ? null : $this->KilometerPerHour * DistanceUnitSystem::MILE_MULTIPLIER;
    }

    public function unit(): string
    {
        if ($this->UnitSystem->isImperial()) {
            return new MilesPerHour()->getUnit();
        }

        return new KilometerPerHour()->getUnit();
    }

    public function string(bool $withUnit = true, int $decimals = 0): string
    {
        $value = $this->valueInPreferredUnit();
        if ($value === null) {
            return '';
        }

        return number_format($value, $decimals) . ($withUnit ? '&nbsp;' . $this->unit() : '');
    }
}
