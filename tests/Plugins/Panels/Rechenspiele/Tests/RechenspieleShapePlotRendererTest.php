<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Panels\Rechenspiele\Tests;

use DateTimeZone;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Plugins\Panels\Rechenspiele\RechenspieleShapePlotRenderer;

#[Group('plugin')]
final class RechenspieleShapePlotRendererTest extends TestCase
{
    public function testTsbPlotRetainsTheSixLegacySeriesAndAxes(): void
    {
        $plot = $this->render('tsb');

        $this->assertSame('formlasthalftsb', $plot['plot_id']);
        $this->assertNotNull($plot['chart']);
        $this->assertSame('formlasthalftsb', $plot['chart']['id']);
        $specification = json_decode($plot['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(['Fitness (CTL)', 'Fatigue (ATL)', 'avg. VO2max', 'TRIMP', 'VO2max', 'Marathon shape'], array_column($specification['series'], 'name'));
        $this->assertCount(4, $specification['yAxes']);
        $this->assertSame('month-short', $specification['xAxis']['formatter']['kind']);
        $this->assertTrue($specification['xAxis']['splitLine']);
        $this->assertSame([true, false, false, false], array_column($specification['yAxes'], 'splitLine'));
        $this->assertSame(44, $specification['yAxes'][2]['offset']);
        $this->assertSame(88, $specification['yAxes'][3]['offset']);
        $this->assertSame('bar', $specification['series'][3]['type']);
        $this->assertSame(2, $specification['series'][3]['axis']);
        $this->assertSame(2, $specification['series'][3]['barWidth']);
        $this->assertSame(4, $specification['series'][3]['z']);
        $this->assertSame('scatter', $specification['series'][4]['type']);
        $this->assertSame(1, $specification['series'][4]['axis']);
        $this->assertSame(4, $specification['series'][4]['symbolSize']);
        $this->assertSame(5, $specification['series'][4]['z']);
        $this->assertSame(3, $specification['series'][5]['axis']);
        $this->assertSame(100, $specification['yAxes'][0]['max']);
        $this->assertEqualsWithDelta(100.0, $specification['yAxes'][2]['max'], PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(0.7, $specification['series'][0]['fillOpacity'], PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(0.4, $specification['series'][1]['fillOpacity'], PHP_FLOAT_EPSILON);
    }

    public function testBanisterPlotAddsTsbSeries(): void
    {
        $plot = $this->render('banister');

        $this->assertSame('formlasthalfbanister', $plot['plot_id']);
        $this->assertNotNull($plot['chart']);
        $specification = json_decode($plot['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertCount(7, $specification['series']);
        $this->assertSame('TSB', $specification['series'][1]['name']);
        $this->assertSame([[1760000000000, -6.0]], $specification['series'][1]['data']);
        $this->assertSame('bar', $specification['series'][4]['type']);
        $this->assertEqualsWithDelta(0.3, $specification['series'][2]['fillOpacity'], PHP_FLOAT_EPSILON);
    }

    public function testMissingHistoryProducesPlotErrorWithoutThrowing(): void
    {
        $plot = new RechenspieleShapePlotRenderer(new \Runalyze\Tests\Fake\FakeTranslator())->render(
            'lastyear',
            'tsb',
            [],
            [],
            [],
            [],
            [],
            [],
            [],
            false,
            0.0,
            false,
            new DateTimeZone('UTC')
        );

        $this->assertSame('formlastyeartsb', $plot['plot_id']);
        $this->assertNull($plot['chart']);
    }

    /**
     * @return array{plot_id: string, chart: array{id: string, width: int, height: int, specification: string}|null}
     */
    private function render(string $model): array
    {
        return new RechenspieleShapePlotRenderer(new \Runalyze\Tests\Fake\FakeTranslator())->render(
            'lasthalf',
            $model,
            [
                '1760000000000' => 24.0,
            ],
            [
                '1760000000000' => 18.0,
            ],
            [
                '1760000000000' => -6.0,
            ],
            [
                '1760000000000' => 50.0,
            ],
            [
                '1760000000000' => 45.0,
            ],
            [
                '1760000000000' => 46.0,
            ],
            [
                '1760000000000' => 70,
            ],
            true,
            50.0,
            true,
            new DateTimeZone('UTC')
        );
    }
}
