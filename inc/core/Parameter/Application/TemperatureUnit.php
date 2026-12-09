<?php

declare(strict_types=1);

/**
 * This file contains class::TemperatureUnit
 * @package Runalyze\Parameter\Application
 */

namespace Runalyze\Parameter\Application;

use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Temperature Unit
 * @author Hannes Christiansen
 * @author Michael Pohl
 * @package Runalyze\Parameter\Application
 */
class TemperatureUnit extends \Runalyze\Parameter\Select
{
    /**
     * Celsius
     */
    public const string CELSIUS = '°C';

    /**
     * Fahrenheit
     */
    public const string FAHRENHEIT = '°F';

    private readonly TranslatorInterface $translator;

    /**
     * Construct
     */
    public function __construct(
        string $default = self::CELSIUS,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($default, [
            'options' => [
                self::CELSIUS => $this->translator->trans('Celsius (°C)'),
                self::FAHRENHEIT => $this->translator->trans('Fahrenheit (°F)'),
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

    /**
     * Get current user temperature unit
     * @return string
     */
    public function unit(): mixed
    {
        return $this->value();
    }

    /**
     * @param float $celsius [°C]
     * @return float [°C|°F]
     */
    public function celsiusToUnit($celsius)
    {
        if ($this->isFahrenheit()) {
            return $celsius * 1.8 + 32;
        }

        return $celsius;
    }
}
