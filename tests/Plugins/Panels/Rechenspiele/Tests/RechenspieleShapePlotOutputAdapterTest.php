<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Panels\Rechenspiele\Tests;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Plugins\Panels\Rechenspiele\RechenspieleShapePlotOutputAdapter;
use Runalyze\Plugins\Panels\Rechenspiele\RechenspieleShapePlotRenderer;

#[Group('plugin')]
final class RechenspieleShapePlotOutputAdapterTest extends TestCase
{
    public function testTsbPlotContainsCalculatedSeriesAndRetainsItsId(): void
    {
        $plot = $this->adapter()->render('lasthalf', 'tsb', $this->plotData(), new DateTimeZone('UTC'));

        $this->assertSame('formlasthalftsb', $plot['plot_id']);
        $this->assertNotNull($plot['chart']);
        $this->assertSame('formlasthalftsb', $plot['chart']['id']);
        $specification = json_decode($plot['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('Fitness (CTL)', $specification['series'][0]['name']);
        $this->assertSame([[1760000000000, 18.0]], $specification['series'][0]['data']);
        $this->assertSame('Marathon shape', $specification['series'][5]['name']);
        $this->assertSame(1760000000000, $specification['series'][0]['markings'][0]['from']);
        $this->assertSame(1760086400000, $specification['series'][0]['markings'][0]['to']);
    }

    public function testBanisterPlotIncludesTsbAndPreservesYearLimit(): void
    {
        $plotData = $this->plotData();
        $plotData['limited_year'] = 2025;
        $plotData['mark_future'] = false;

        $plot = $this->adapter()->render('2025', 'banister', $plotData, new DateTimeZone('UTC'));

        $this->assertSame('form2025banister', $plot['plot_id']);
        $this->assertNotNull($plot['chart']);
        $this->assertSame('form2025banister', $plot['chart']['id']);
        $specification = json_decode($plot['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('TSB', $specification['series'][1]['name']);
        $this->assertSame(new DateTimeImmutable('2025-01-01 01:00:00 UTC')->getTimestamp() * 1000, $specification['xAxis']['min']);
        $this->assertSame(new DateTimeImmutable('2025-12-31 01:00:00 UTC')->getTimestamp() * 1000, $specification['xAxis']['max']);
        $this->assertArrayNotHasKey('markings', $specification['series'][0]);
    }

    public function testYearLimitsFollowExplicitTimezonesAcrossSequentialRenders(): void
    {
        $adapter = $this->adapter();
        $plotData = $this->plotData();
        $plotData['limited_year'] = 2025;
        $plotData['mark_future'] = false;

        foreach ([
            ['Europe/Berlin', '00:00:00'],
            ['America/New_York', '06:00:00'],
            ['Europe/Berlin', '00:00:00'],
        ] as [$timezone, $utcTime]) {
            $plot = $adapter->render('2025', 'tsb', $plotData, new DateTimeZone($timezone));

            $this->assertNotNull($plot['chart']);
            $specification = json_decode($plot['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame(new DateTimeImmutable('2025-01-01 ' . $utcTime . ' UTC')->getTimestamp() * 1000, $specification['xAxis']['min']);
            $this->assertSame(new DateTimeImmutable('2025-12-31 ' . $utcTime . ' UTC')->getTimestamp() * 1000, $specification['xAxis']['max']);
        }
    }

    public function testMissingHistoryUsesTheRendererNoDataState(): void
    {
        $plot = $this->adapter()->render('lastyear', 'tsb', null, new DateTimeZone('UTC'));

        $this->assertSame('formlastyeartsb', $plot['plot_id']);
        $this->assertNull($plot['chart']);
    }

    /**
     * @return array{
     *     atl: array<int, float>,
     *     ctl: array<int, float>,
     *     tsb: array<int, float>,
     *     trimp: array<int, float>,
     *     vo2max: array<int, float>,
     *     vo2max_day: array<int, float>,
     *     marathon_shape: array<int, int>,
     *     max_atl: int,
     *     max_ctl: int,
     *     max_trimp: float,
     *     show_in_percent: bool,
     *     calculate_maxima: bool,
     *     limited_year: ?int,
     *     mark_future: bool,
     *     today_timestamp: int,
     *     last_timestamp: string
     * }
     */
    private function plotData(): array
    {
        return [
            'atl' => [
                '1760000000000' => 24.0,
            ],
            'ctl' => [
                '1760000000000' => 18.0,
            ],
            'tsb' => [
                '1760000000000' => -6.0,
            ],
            'trimp' => [
                '1760000000000' => 50.0,
            ],
            'vo2max' => [
                '1760000000000' => 45.0,
            ],
            'vo2max_day' => [
                '1760000000000' => 46.0,
            ],
            'marathon_shape' => [
                '1760000000000' => 70,
            ],
            'max_atl' => 100,
            'max_ctl' => 100,
            'max_trimp' => 50.0,
            'show_in_percent' => true,
            'calculate_maxima' => false,
            'limited_year' => null,
            'mark_future' => true,
            'today_timestamp' => 1760000000,
            'last_timestamp' => '1760086400000',
        ];
    }

    private function adapter(): RechenspieleShapePlotOutputAdapter
    {
        return new RechenspieleShapePlotOutputAdapter(new RechenspieleShapePlotRenderer(new \Runalyze\Tests\Fake\FakeTranslator()));
    }
}
