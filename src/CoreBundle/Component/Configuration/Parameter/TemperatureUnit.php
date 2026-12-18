<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter;

use Runalyze\Metrics\Temperature\Unit\Fahrenheit;
use Runalyze\Parameter\Select;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Temperature Unit
 * @author Hannes Christiansen
 * @author Michael Pohl
 */
class TemperatureUnit extends Select
{
    /**
     * Celsius
     */
    public const string CELSIUS = '°C';

    /**
     * Fahrenheit
     */
    public const string FAHRENHEIT = '°F';

    public function __construct(
        TranslatorInterface $translator,
        string $default = self::CELSIUS
    ) {
        parent::__construct($default, [
            'options' => [
                self::CELSIUS => $translator->trans('Celsius (°C)'),
                self::FAHRENHEIT => $translator->trans('Fahrenheit (°F)'),
            ],
        ]);
    }

    /**
     * Is celsius?
     */
    public function isCelsius(): bool
    {
        return $this->value() == self::CELSIUS;
    }

    /**
     * Is fahrenheit?
     */
    public function isFahrenheit(): bool
    {
        return $this->value() == self::FAHRENHEIT;
    }

    public function unit(): string
    {
        return $this->valueAsString();
    }

    /**
     * @param float $celsius [°C]
     * @return float [°C|°F]
     */
    public function celsiusToUnit(float $celsius): float
    {
        if ($this->isFahrenheit()) {
            return new Fahrenheit()->fromBaseUnit($celsius);
        }

        return $celsius;
    }
}
