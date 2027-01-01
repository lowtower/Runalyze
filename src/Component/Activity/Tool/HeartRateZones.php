<?php

declare(strict_types=1);

namespace App\Component\Activity\Tool;

/**
 * Heart rate zones of an activity, each zone starts at its lower bound.
 *
 * The bounds of the recording device are preferred over the bounds of the sport. Without any bounds, a zone starts at
 * every 10 % of the maximal heart rate.
 */
final readonly class HeartRateZones
{
    /**
     * Bound of a sport: [text:]bpm[:color], e.g. 165, 165:#ff0000, Anaerobic:165 or Anaerobic:165:#ff0000
     */
    private const string PATTERN = '/^(?:([^:\n]{1,25}):)?(\d{2,3})(?::(#[0-9a-fA-F]{6}))?$/D';

    private const array COLORS = ['var(--color-zone-1)', 'var(--color-zone-2)', 'var(--color-zone-3)', 'var(--color-zone-4)', 'var(--color-zone-5)', 'var(--color-zone-5)'];

    private const array DEVICE_ZONES = ['B1 Warm up', 'B2 Easy', 'B3 Aerob', 'B4 Intensiv', 'B5 Maximal', 'B6 Override'];

    /**
     * @var non-empty-list<array{hr: int, t?: string, c?: string}>
     */
    private array $zones;

    public HeartRateZoneSource $source;

    /**
     * @param array<int, float|int|numeric-string|null>|null $deviceBounds
     * @param array<int, string|null>|null $sportBounds
     */
    public function __construct(?array $deviceBounds, ?array $sportBounds, int $maximalHeartRate)
    {
        $sportZones = self::sportZones($sportBounds ?? []);

        if ($deviceBounds !== null && count($deviceBounds) === count(self::DEVICE_ZONES)) {
            $this->zones = self::deviceZones($deviceBounds);
            $this->source = HeartRateZoneSource::Activity;
        } elseif ($sportZones !== []) {
            $this->zones = $sportZones;
            $this->source = HeartRateZoneSource::Sport;
        } else {
            $this->zones = self::defaultZones($maximalHeartRate);
            $this->source = HeartRateZoneSource::Default;
        }
    }

    public static function isValidBound(string $bound): bool
    {
        return preg_match(self::PATTERN, $bound) === 1;
    }

    /**
     * @param array<int, string> $bounds
     * @return list<string> ascending by heart rate, bounds without a heart rate are first
     */
    public static function sortBounds(array $bounds): array
    {
        usort($bounds, static fn (string $a, string $b): int => self::heartRateOf($a) <=> self::heartRateOf($b));

        return $bounds;
    }

    /**
     * @param int $minimum lowest heart rate of the activity [bpm]
     * @param int $maximum highest heart rate of the activity [bpm]
     * @return array<int, array{hr: int, t?: string, c?: string}> highest zone first, zone 0 contains everything below the
     *                                                             first bound. A bound above the maximum closes the last zone.
     */
    public function between(int $minimum, int $maximum): array
    {
        $zones = [
            [
                'hr' => $minimum < $this->zones[0]['hr'] ? $minimum : 0,
            ],
            ...$this->zones,
        ];

        if ($maximum >= $zones[count($zones) - 1]['hr']) {
            $zones[] = [
                'hr' => $maximum + 1,
            ];
        }

        return array_reverse($zones, true);
    }

    /**
     * Zones without a color get one of the theme that fits to their position.
     *
     * @param array<int, float|int> $histogram seconds by heart rate [bpm], ascending
     * @return list<array{start: int, end: int, text: string, color: string|null, percentage: float}> lowest zone first,
     *                                                                                               without unused zones
     */
    public function shares(array $histogram): array
    {
        $total = array_sum($histogram);
        if ($total <= 0) {
            return [];
        }

        $shares = [];
        $zones = array_reverse($this->between((int) array_key_first($histogram), (int) array_key_last($histogram)), true);
        foreach ($zones as $index => $zone) {
            $end = isset($zones[$index + 1]) ? $zones[$index + 1]['hr'] - 1 : (int) array_key_last($histogram);
            $seconds = array_sum(array_filter($histogram, static fn (int $bpm): bool => $bpm >= $zone['hr'] && $bpm <= $end, ARRAY_FILTER_USE_KEY));
            if ($seconds > 0) {
                $shares[] = [
                    'start' => $zone['hr'],
                    'end' => $end,
                    'text' => $zone['t'] ?? '',
                    'color' => $zone['c'] ?? ($this->source === HeartRateZoneSource::Sport ? $this->themeColor($index) : null),
                    'percentage' => 100.0 * $seconds / $total,
                ];
            }
        }

        return $shares;
    }

    private function themeColor(int $index): ?string
    {
        return $index === 0 ? null : self::COLORS[(int) ceil(5 * $index / count($this->zones)) - 1];
    }

    /**
     * @param non-empty-array<int, float|int|numeric-string|null> $bounds
     * @return non-empty-list<array{hr: int, t: string, c: string}>
     */
    private static function deviceZones(array $bounds): array
    {
        return array_map(
            static fn (float|int|string|null $bound, string $text, string $color): array => [
                'hr' => (int) $bound,
                't' => $text,
                'c' => $color,
            ],
            array_values($bounds),
            self::DEVICE_ZONES,
            self::COLORS
        );
    }

    /**
     * @param array<int, string|null> $bounds
     * @return list<array{hr: int, t?: string, c?: string}>
     */
    private static function sportZones(array $bounds): array
    {
        $zones = [];

        foreach ($bounds as $bound) {
            if (preg_match(self::PATTERN, $bound ?? '', $matches, PREG_UNMATCHED_AS_NULL) === 1) {
                $zones[] = self::zone((int) $matches[2], $matches[1], $matches[3]);
            }
        }

        return $zones;
    }

    /**
     * @return non-empty-list<array{hr: int, t?: string, c?: string}>
     */
    private static function defaultZones(int $maximalHeartRate): array
    {
        return array_map(
            static fn (int $tenth): array => self::zone((int) ($maximalHeartRate * $tenth / 10) + 1, null, self::COLORS[$tenth - 5] ?? null),
            range(3, 10)
        );
    }

    /**
     * @return array{hr: int, t?: string, c?: string}
     */
    private static function zone(int $heartRate, ?string $text, ?string $color): array
    {
        $zone = [
            'hr' => $heartRate,
        ];

        if ($text !== null) {
            $zone['t'] = $text;
        }

        if ($color !== null) {
            $zone['c'] = $color;
        }

        return $zone;
    }

    private static function heartRateOf(string $bound): int
    {
        return (int) array_find(explode(':', $bound), static fn (string $part): bool => ctype_digit($part));
    }
}
