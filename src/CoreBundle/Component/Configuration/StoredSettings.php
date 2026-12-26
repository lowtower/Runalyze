<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration;

/**
 * Limits of numeric settings, whose stored values may be invalid, e.g. after the import of a backup.
 */
final class StoredSettings
{
    /**
     * Highest number of days for all periods, about 100 years
     */
    private const int MAXIMAL_DAYS = 36500;

    /**
     * @var array<string, array{min: int, max: int}>
     */
    public const array INTEGER_LIMITS = [
        'ELEVATION_TRESHOLD' => [
            'min' => 0,
            'max' => PHP_INT_MAX,
        ],
        'VO2MAX_DAYS' => [
            'min' => 1,
            'max' => self::MAXIMAL_DAYS,
        ],
        'VO2MAX_CORRECTION_POSITIVE_ELEVATION' => [
            'min' => PHP_INT_MIN,
            'max' => PHP_INT_MAX,
        ],
        'VO2MAX_CORRECTION_NEGATIVE_ELEVATION' => [
            'min' => PHP_INT_MIN,
            'max' => PHP_INT_MAX,
        ],
        'ATL_DAYS' => [
            'min' => 1,
            'max' => self::MAXIMAL_DAYS,
        ],
        'CTL_DAYS' => [
            'min' => 1,
            'max' => self::MAXIMAL_DAYS,
        ],
        'BE_MIN_KM_FOR_LONGJOG' => [
            'min' => 0,
            'max' => PHP_INT_MAX,
        ],
        'BE_DAYS_FOR_LONGJOGS' => [
            'min' => 1,
            'max' => self::MAXIMAL_DAYS,
        ],
        'BE_DAYS_FOR_WEEK_KM' => [
            'min' => 1,
            'max' => self::MAXIMAL_DAYS,
        ],
        'BE_DAYS_FOR_WEEK_KM_MIN' => [
            'min' => 1,
            'max' => self::MAXIMAL_DAYS,
        ],
    ];

    private const array DECIMALS_LIMITS = [
        'min' => 0,
        'max' => 3,
    ];

    /**
     * @param array<string, string> $settings values by "category.KEY"
     * @return array<string, string> too large numbers are limited, other invalid numbers are removed, so that their default values are used
     */
    public static function withValidNumbers(array $settings): array
    {
        $limits = [
            ...self::INTEGER_LIMITS,
            'TRAINING_DECIMALS' => self::DECIMALS_LIMITS,
        ];

        foreach ($settings as $name => $value) {
            $key = substr((string) strrchr($name, '.'), 1);

            if (! isset($limits[$key])) {
                continue;
            }

            if (preg_match('/\A[+-]?[0-9]+\z/', $value) !== 1 || (int) $value < $limits[$key]['min']) {
                unset($settings[$name]);
            } elseif ((int) $value > $limits[$key]['max']) {
                $settings[$name] = (string) $limits[$key]['max'];
            }
        }

        return $settings;
    }
}
