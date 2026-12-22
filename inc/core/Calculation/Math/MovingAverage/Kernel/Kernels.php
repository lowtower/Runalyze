<?php

/**
 * This file contains class::Kernels
 * @package Runalyze\Calculation\Math\MovingAverage\Kernel
 */

namespace Runalyze\Calculation\Math\MovingAverage\Kernel;

use Runalyze\Common\Enum\AbstractEnum;

/**
 * Enum for available kernels
 *
 * @author Hannes Christiansen
 * @package Runalyze\Calculation\Math\MovingAverage\Kernel
 *
 * @extends AbstractEnum<int>
 */
final class Kernels extends AbstractEnum
{
    public const int UNIFORM = 1;

    public const int TRIANGULAR = 2;

    public const int EPANECHNIKOV = 3;

    public const int QUARTIC = 4;

    public const int TRIWEIGHT = 5;

    public const int TRICUBE = 6;

    public const int GAUSSIAN = 7;

    public const int COSINE = 8;

    public const int LOGISTIC = 9;

    /**
     * Get exporter
     * @param int $kernelid int from internal enum
     * @throws \InvalidArgumentException
     */
    public static function get(int $kernelid, float $width): AbstractKernel
    {
        $classNames = self::classNamesArray();

        if (! isset($classNames[$kernelid])) {
            throw new \InvalidArgumentException('Invalid kernel id "' . $kernelid . '".');
        }

        return new $classNames[$kernelid]($width);
    }

    /**
     * Get array with class names
     * @return array<int, class-string<AbstractKernel>>
     */
    private static function classNamesArray(): array
    {
        return [
            self::UNIFORM => Uniform::class,
            self::TRIANGULAR => Triangular::class,
            self::EPANECHNIKOV => Epanechnikov::class,
            self::QUARTIC => Quartic::class,
            self::TRIWEIGHT => Triweight::class,
            self::TRICUBE => Tricube::class,
            self::GAUSSIAN => Gaussian::class,
            self::COSINE => Cosine::class,
            self::LOGISTIC => Logistic::class,
        ];
    }
}
