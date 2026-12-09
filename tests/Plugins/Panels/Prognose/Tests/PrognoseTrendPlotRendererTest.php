<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Panels\Prognose\Tests;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Plugins\Panels\Prognose\PrognoseTrendPlotRenderer;

#[Group('plugin')]
final class PrognoseTrendPlotRendererTest extends TestCase
{
    public function testRendersEachSeriesForCustomDistance(): void
    {
        $plot = new PrognoseTrendPlotRenderer(new \Runalyze\Tests\Fake\FakeTranslator())->render(
            5.72,
            [
                '1760000000000' => 1200000.0,
            ],
            [
                '1760000000000' => 1300000.0,
            ],
            [],
            true
        );

        $this->assertSame('formverlauf_5_72', $plot['plot_id']);
        $this->assertNotNull($plot['chart']);
        $this->assertSame('formverlauf_5_72', $plot['chart']['id']);
        $specification = json_decode($plot['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('time', $specification['xAxis']['type']);
        $this->assertSame('duration', $specification['yAxes'][0]['formatter']['kind']);
        $this->assertSame([[1760000000000, 1200000.0]], $specification['series'][0]['data']);
        $this->assertSame([[1760000000000, 1300000.0]], $specification['series'][1]['data']);
        $this->assertSame('scatter', $specification['series'][2]['type']);
        $this->assertSame([], $specification['series'][2]['data']);
    }

    public function testDurationTicksUseClockIntervalsAndIncludeAllSeries(): void
    {
        $plot = new PrognoseTrendPlotRenderer(new \Runalyze\Tests\Fake\FakeTranslator())->render(10.0, [
            1760000000000 => 2700000.0,
            1785920000000 => 4800000.0,
        ], [
            1760000000000 => 3000000.0,
            1785920000000 => 4860000.0,
        ], [
            [
                'id' => 11,
                'time' => 1765000000,
                'official_time' => 2550.0,
            ],
        ], true);

        $this->assertNotNull($plot['chart']);
        $specification = json_decode($plot['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('month-short', $specification['xAxis']['formatter']['kind']);
        $this->assertSame(300000, $specification['yAxes'][0]['interval']);
        $this->assertEqualsWithDelta(2400000.0, $specification['yAxes'][0]['min'], PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(5100000.0, $specification['yAxes'][0]['max'], PHP_FLOAT_EPSILON);
    }

    public function testConstantDurationHasNonDegenerateAxis(): void
    {
        $plot = new PrognoseTrendPlotRenderer(new \Runalyze\Tests\Fake\FakeTranslator())->render(10.0, [
            1760000000000 => 2700000.0,
        ], [], [], true);

        $this->assertNotNull($plot['chart']);
        $specification = json_decode($plot['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('day-month', $specification['xAxis']['formatter']['kind']);
        $this->assertLessThan($specification['yAxes'][0]['max'], $specification['yAxes'][0]['min']);
    }

    public function testFiltersFunCompetitionsWithoutDroppingOfficialResults(): void
    {
        $checked = [];
        $plot = new PrognoseTrendPlotRenderer(new \Runalyze\Tests\Fake\FakeTranslator())->render(
            10.0,
            [],
            [],
            [
                [
                    'id' => 11,
                    'time' => 1750000000,
                    'official_time' => 2200.0,
                ],
                [
                    'id' => 12,
                    'time' => 1750001000,
                    'official_time' => 2300.0,
                ],
            ],
            true,
            static function (int $id) use (&$checked): bool {
                $checked[] = $id;

                return $id === 12;
            }
        );

        $this->assertSame([11, 12], $checked);
        $this->assertNotNull($plot['chart']);
        $specification = json_decode($plot['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([2200000.0], array_column($specification['series'][2]['data'], 1));
    }

    public function testSortsTimestampsAndPreservesZeroAsMissing(): void
    {
        $plot = new PrognoseTrendPlotRenderer(new \Runalyze\Tests\Fake\FakeTranslator())->render(10.0, [
            2000 => 0.0,
            1000 => 5000000.0,
        ], [], [], true);

        $this->assertNotNull($plot['chart']);
        $specification = json_decode($plot['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([[1000, 5000000.0], [2000, null]], $specification['series'][0]['data']);
    }

    public function testMissingHistoryDoesNotInspectRaceResults(): void
    {
        $checked = [];
        $plot = new PrognoseTrendPlotRenderer(new \Runalyze\Tests\Fake\FakeTranslator())->render(
            10.0,
            [],
            [],
            [[
                'id' => 11,
                'time' => 1750000000,
                'official_time' => 2200.0,
            ]],
            false,
            static function (int $id) use (&$checked): bool {
                $checked[] = $id;

                return false;
            }
        );

        $this->assertSame([], $checked);
        $this->assertSame('formverlauf_10', $plot['plot_id']);
        $this->assertNull($plot['chart']);
    }
}
