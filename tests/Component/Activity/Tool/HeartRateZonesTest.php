<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\Tool;

use App\Component\Activity\Tool\HeartRateZones;
use App\Component\Activity\Tool\HeartRateZoneSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class HeartRateZonesTest extends TestCase
{
    private const array DEVICE_ZONES = [
        1 => [
            'hr' => 90,
            't' => 'B1 Warm up',
            'c' => 'var(--color-zone-1)',
        ],
        2 => [
            'hr' => 100,
            't' => 'B2 Easy',
            'c' => 'var(--color-zone-2)',
        ],
        3 => [
            'hr' => 120,
            't' => 'B3 Aerob',
            'c' => 'var(--color-zone-3)',
        ],
        4 => [
            'hr' => 130,
            't' => 'B4 Intensiv',
            'c' => 'var(--color-zone-4)',
        ],
        5 => [
            'hr' => 135,
            't' => 'B5 Maximal',
            'c' => 'var(--color-zone-5)',
        ],
        6 => [
            'hr' => 180,
            't' => 'B6 Override',
            'c' => 'var(--color-zone-5)',
        ],
    ];

    private const array DEFAULT_ZONES = [
        1 => [
            'hr' => 31,
        ],
        2 => [
            'hr' => 41,
        ],
        3 => [
            'hr' => 51,
            'c' => 'var(--color-zone-1)',
        ],
        4 => [
            'hr' => 61,
            'c' => 'var(--color-zone-2)',
        ],
        5 => [
            'hr' => 71,
            'c' => 'var(--color-zone-3)',
        ],
        6 => [
            'hr' => 81,
            'c' => 'var(--color-zone-4)',
        ],
        7 => [
            'hr' => 91,
            'c' => 'var(--color-zone-5)',
        ],
        8 => [
            'hr' => 101,
            'c' => 'var(--color-zone-5)',
        ],
    ];

    private const array SPORT_ZONES = [
        1 => [
            'hr' => 70,
            't' => 't1',
            'c' => '#000011',
        ],
        2 => [
            'hr' => 100,
            'c' => '#002200',
        ],
        3 => [
            'hr' => 120,
            't' => 't3',
        ],
    ];

    #[DataProvider('validBounds')]
    public function testValidBound(string $bound): void
    {
        $this->assertTrue(HeartRateZones::isValidBound($bound));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function validBounds(): iterable
    {
        yield 'text, heart rate and color' => ['t1:130:#1A345c'];
        yield 'text and heart rate' => ['t2:13'];
        yield 'heart rate and color' => ['165:#ff0000'];
        yield 'heart rate' => ['130'];
        yield 'longest text' => [str_repeat('x', 25) . ':130'];
    }

    #[DataProvider('invalidBounds')]
    public function testInvalidBound(string $bound): void
    {
        $this->assertFalse(HeartRateZones::isValidBound($bound));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidBounds(): iterable
    {
        yield 'empty' => [''];
        yield 'text' => ['t1'];
        yield 'color' => ['#000000'];
        yield 'missing heart rate' => ['t1::#000000'];
        yield 'wrong separator' => ['t1:130|#000000'];
        yield 'missing separator' => ['t1:130#000000'];
        yield 'heart rate too short' => ['t1:1:#000000'];
        yield 'heart rate too long' => ['t1:1234:#000000'];
        yield 'color too short' => ['t1:80:#00000'];
        yield 'color not hexadecimal' => ['123:#G00000'];
        yield 'color with separator' => ['123:#000:00'];
        yield 'text with separator' => ['a:b:130'];
        yield 'text too long' => [str_repeat('x', 26) . ':80'];
        yield 'trailing line break' => ["130\n"];
    }

    /**
     * @param list<string> $expected
     * @param list<string> $bounds
     */
    #[DataProvider('unsortedBounds')]
    public function testSortsBoundsByHeartRate(array $expected, array $bounds): void
    {
        $this->assertSame($expected, HeartRateZones::sortBounds($bounds));
    }

    /**
     * @return iterable<string, array{list<string>, list<string>}>
     */
    public static function unsortedBounds(): iterable
    {
        yield 'different heart rates' => [['1', 't2:13', 't1:130:#000000'], ['t1:130:#000000', 't2:13', '1']];
        yield 'equal heart rates keep their order' => [
            ['t2:50', 't1:100:#000000', '100:#111111', 't3:100'],
            ['t1:100:#000000', '100:#111111', 't2:50', 't3:100'],
        ];
        yield 'bounds without heart rate are first' => [
            ['invalid', '', '1', 't2:13', 't1:130:#000000'],
            ['t1:130:#000000', 'invalid', 't2:13', '', '1'],
        ];
    }

    public function testSharesOfZonesInAnActivity(): void
    {
        $shares = new HeartRateZones(null, null, 200)->shares([
            90 => 30,
            130 => 90,
            141 => 60,
            145 => 120,
        ]);

        $this->assertSame([10.0, 30.0, 60.0], array_column($shares, 'percentage'));
        $this->assertSame([81, 121, 141], array_column($shares, 'start'));
        $this->assertSame([100, 140, 160], array_column($shares, 'end'));
        $this->assertSame([null, 'var(--color-zone-2)', 'var(--color-zone-3)'], array_column($shares, 'color'));
    }

    public function testSportZonesWithoutColorsGetThemeColorsInTheSharesOfAnActivity(): void
    {
        $shares = new HeartRateZones(null, ['Easy:130', 'Hard:165:#ff0000', '180'], 200)->shares([
            100 => 10,
            130 => 10,
            170 => 10,
            185 => 10,
        ]);

        $this->assertSame(['', 'Easy', 'Hard', ''], array_column($shares, 'text'));
        $this->assertSame([null, 'var(--color-zone-2)', '#ff0000', 'var(--color-zone-5)'], array_column($shares, 'color'));
        $this->assertSame([129, 164, 179, 185], array_column($shares, 'end'));
    }

    public function testActivityWithoutTimeHasNoShares(): void
    {
        $zones = new HeartRateZones(null, null, 200);

        $this->assertSame([], $zones->shares([]));
        $this->assertSame([], $zones->shares([
            120 => 0,
        ]));
    }

    /**
     * @param array<int, numeric-string>|null $deviceBounds
     * @param array<int, string|null>|null $sportBounds
     * @param array<int, array{hr: int, t?: string, c?: string}> $expected
     */
    #[DataProvider('activities')]
    public function testZonesOfActivity(?array $deviceBounds, ?array $sportBounds, int $minimum, int $maximum, HeartRateZoneSource $source, array $expected): void
    {
        $zones = new HeartRateZones($deviceBounds, $sportBounds, 100);

        $this->assertSame($source, $zones->source);
        $this->assertSame(array_reverse($expected, true), $zones->between($minimum, $maximum));
    }

    /**
     * @return iterable<string, array{array<int, numeric-string>|null, array<int, string|null>|null, int, int, HeartRateZoneSource, array<int, array{hr: int, t?: string, c?: string}>}>
     */
    public static function activities(): iterable
    {
        $deviceBounds = ['90', '100', '120', '130', '135', '180'];
        $sportBounds = ['t1:70:#000011', '100:#002200', 't3:120'];

        yield 'device zones, activity starts below' => [$deviceBounds, $sportBounds, 25, 130, HeartRateZoneSource::Activity, [
            0 => [
                'hr' => 25,
            ],
        ] + self::DEVICE_ZONES];
        yield 'device zones, activity ends above' => [$deviceBounds, null, 95, 190, HeartRateZoneSource::Activity, [
            0 => [
                'hr' => 0,
            ],
        ] + self::DEVICE_ZONES + [
            7 => [
                'hr' => 191,
            ],
        ]];
        yield 'default zones, activity starts below' => [null, null, 5, 80, HeartRateZoneSource::Default, [
            0 => [
                'hr' => 5,
            ],
        ] + self::DEFAULT_ZONES];
        yield 'default zones, activity ends above' => [null, [], 55, 110, HeartRateZoneSource::Default, [
            0 => [
                'hr' => 0,
            ],
        ] + self::DEFAULT_ZONES + [
            9 => [
                'hr' => 111,
            ],
        ]];
        yield 'default zones instead of invalid sport zones' => [null, [null, 'invalid'], 5, 80, HeartRateZoneSource::Default, [
            0 => [
                'hr' => 5,
            ],
        ] + self::DEFAULT_ZONES];
        yield 'sport zones, activity in between' => [null, $sportBounds, 71, 110, HeartRateZoneSource::Sport, [
            0 => [
                'hr' => 0,
            ],
        ] + self::SPORT_ZONES];
        yield 'sport zones instead of incomplete device zones' => [['90'], $sportBounds, 52, 160, HeartRateZoneSource::Sport, [
            0 => [
                'hr' => 52,
            ],
        ] + self::SPORT_ZONES + [
            4 => [
                'hr' => 161,
            ],
        ]];
    }
}
