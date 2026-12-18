<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter;

use Runalyze\Parameter\Select;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * System for distance units (metric / imperial)
 * @author Hannes Christiansen & Michael Pohl
 */
class DistanceUnitSystem extends Select
{
    /**
     * Metric system (km, m, cm)
     */
    public const string METRIC = 'metric';

    /**
     * Imperial system (miles, feet, yards)
     */
    public const string IMPERIAL = 'imperial';

    /**
     * Factor: km => miles
     */
    public const float MILE_MULTIPLIER = 0.621371192;

    /**
     * Factor: km => yards
     */
    public const float YARD_MULTIPLIER = 1093.6133;

    /**
     * Factor: km => feet
     */
    public const float FEET_MULTIPLIER = 3280.84;

    /**
     * Unit: km
     */
    public const string KM = 'km';

    /**
     * Unit: meter
     */
    public const string METER = 'm';

    /**
     * Unit: cm
     */
    public const string CM = 'cm';

    /**
     * Unit: miles
     */
    public const string MILES = 'mi';

    /**
     * Unit: yards
     */
    public const string YARDS = 'yd';

    /**
     * Unit: feet
     */
    public const string FEET = 'ft';

    public function __construct(
        TranslatorInterface $translator,
        string $default = self::METRIC
    ) {
        parent::__construct($default, [
            'options' => [
                self::METRIC => $translator->trans('Metric units'),
                self::IMPERIAL => $translator->trans('Imperial units'),
            ],
        ]);
    }

    public function isMetric(): bool
    {
        return $this->value() == self::METRIC;
    }

    public function isImperial(): bool
    {
        return $this->value() == self::IMPERIAL;
    }

    public function distanceToKmFactor(): float
    {
        if ($this->isImperial()) {
            return 1 / self::MILE_MULTIPLIER;
        }

        return 1;
    }

    public function distanceToPreferredUnitFactor(): float
    {
        if ($this->isImperial()) {
            return self::MILE_MULTIPLIER;
        }

        return 1;
    }

    public function distanceUnit(): string
    {
        return $this->isImperial() ? self::MILES : self::KM;
    }

    public function elevationUnit(): string
    {
        return $this->isImperial() ? self::FEET : self::METER;
    }

    public function strideLengthUnit(): string
    {
        return $this->elevationUnit();
    }
}
