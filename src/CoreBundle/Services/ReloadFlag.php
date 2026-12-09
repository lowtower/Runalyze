<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services;

final class ReloadFlag
{
    public const int NONE = 0;

    public const int DATA_BROWSER = 1;

    public const int TRAINING = 2;

    public const int TRAINING_AND_DATA_BROWSER = 3;

    public const int PLUGINS = 4;

    public const int ALL = 5;

    public const int PAGE = 6;

    public static function combine(int $current, int $new): int
    {
        if ($current === self::PAGE || $new === self::PAGE) {
            return self::PAGE;
        }

        if ($current === self::ALL || $new === self::ALL) {
            return self::ALL;
        }

        $contentFlags = [self::DATA_BROWSER, self::TRAINING, self::TRAINING_AND_DATA_BROWSER];

        if (
            ($current === self::PLUGINS && in_array($new, $contentFlags, true))
            || ($new === self::PLUGINS && in_array($current, $contentFlags, true))
        ) {
            return self::ALL;
        }

        if (
            ($current === self::DATA_BROWSER && $new === self::TRAINING)
            || ($current === self::TRAINING && $new === self::DATA_BROWSER)
        ) {
            return self::TRAINING_AND_DATA_BROWSER;
        }

        return max($current, $new);
    }
}
