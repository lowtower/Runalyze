<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\MonthlyStats;

use Runalyze\Bundle\CoreBundle\Services\Selection\Selection;
use Symfony\Contracts\Translation\TranslatorInterface;

final class MonthlyStatisticsMetricSelection extends Selection
{
    public const string DISTANCE = 'km';

    public const string TIME = 's';

    public const string ELEVATION = 'em';

    public const string ENERGY = 'kcal';

    public const string TRIMP = 'trimp';

    public const string NUMBER = 'n';

    public function __construct(TranslatorInterface $translator, mixed $currentKey = null)
    {
        parent::__construct([
            self::DISTANCE => $translator->trans('by distance'),
            self::TIME => $translator->trans('by time'),
            self::ELEVATION => $translator->trans('by elevation'),
            self::ENERGY => $translator->trans('by energy'),
            self::TRIMP => $translator->trans('by trimp'),
            self::NUMBER => $translator->trans('by number'),
        ], $currentKey);
    }
}
