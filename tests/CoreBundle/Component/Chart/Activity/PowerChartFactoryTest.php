<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Chart\Activity;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\RouteSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\ActivityChart;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollector;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\PowerChartFactory;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\TerrainChartFactory;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\TrackChartData;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class PowerChartFactoryTest extends TestCase
{
    private FakeTranslator $translator;

    protected function setUp(): void
    {
        $this->translator = new FakeTranslator();
    }

    public function testCorrectedElevationAndAuxiliarySeriesKeepTheirOwnAxes(): void
    {
        $route = new RouteSeries([
            RouteSeries::ELEVATIONS_ORIGINAL => [10, 20, 30, 40],
            RouteSeries::ELEVATIONS_CORRECTED => [100, 120, 140, 160],
        ]);
        $context = $this->context($this->trackdata(), $route);
        $chart = new PowerChartFactory($this->translator)->create($context, new DistanceUnitSystem($this->translator), true);
        $spec = $this->specification($chart);

        $this->assertSame('power_42', $chart->templateData()['css_id']);
        $this->assertSame(['Elevation', 'Gradient', 'Power', 'Time', 'Distance'], array_column($spec['series'], 'name'));
        $this->assertSame([0, 1, 2, 3, 4], array_column($spec['series'], 'axis'));
        $this->assertSame([[10000, 110.0], [20000, 140.0], [30000, 160.0]], $spec['series'][0]['data']);
        $this->assertEqualsWithDelta(0.7, $spec['series'][0]['fillOpacity'], PHP_FLOAT_EPSILON);
        $this->assertLessThanOrEqual(110.0, $spec['yAxes'][0]['min']);
        $this->assertGreaterThanOrEqual(160.0, $spec['yAxes'][0]['max']);
        $this->assertTrue($spec['series'][1]['auxiliary']);
        $this->assertFalse($spec['yAxes'][1]['show']);
        $this->assertCount(3, $spec['series'][1]['data']);
        foreach ($spec['series'][1]['data'] as $point) {
            $this->assertEqualsWithDelta(20 / 7, $point[1], 0.000001);
        }

        $this->assertSame([[10000, 200.0], [20000, null], [30000, 0.0]], $spec['series'][2]['data']);
        $this->assertTrue($spec['series'][2]['smooth']);
        $this->assertSame('right', $spec['yAxes'][2]['position']);
        $this->assertSame('W', $spec['yAxes'][2]['formatter']['unit']);
        $this->assertTrue($spec['series'][3]['auxiliary']);
        $this->assertTrue($spec['series'][4]['auxiliary']);
        $this->assertSame([[10000, 10.0], [20000, 20.0], [30000, 30.0]], $spec['series'][3]['data']);
        $this->assertSame([[10000, 0.1], [20000, 0.2], [30000, 0.3]], $spec['series'][4]['data']);
        $this->assertSame(1000, $spec['yAxes'][3]['formatter']['factor']);
        $this->assertTrue($spec['selection']);
        $this->assertArrayNotHasKey('route', $spec);
    }

    public function testImperialElevationAndDistanceAxisUsePreferredUnits(): void
    {
        $route = new RouteSeries([
            RouteSeries::ELEVATIONS_ORIGINAL => [100, 120, 140, 160],
        ]);
        $spec = $this->specification(new PowerChartFactory($this->translator)->create(
            $this->context($this->trackdata(), $route, timeAxis: false),
            new DistanceUnitSystem($this->translator, DistanceUnitSystem::IMPERIAL),
            false
        ));

        $this->assertSame('mi', $spec['xAxis']['formatter']['unit']);
        $this->assertSame('ft', $spec['yAxes'][0]['formatter']['unit']);
        $this->assertSame([[0.1, 361.0], [0.2, 459.0], [0.3, 525.0]], $spec['series'][0]['data']);
        $this->assertSame('mi', $spec['yAxes'][4]['formatter']['unit']);
        $this->assertEqualsWithDelta(DistanceUnitSystem::MILE_MULTIPLIER, $spec['yAxes'][4]['formatter']['factor'], PHP_FLOAT_EPSILON);
        $this->assertFalse($spec['series'][2]['smooth']);
    }

    public function testPowerWithoutRouteOrWithMismatchedRouteHasNoElevationOrGradient(): void
    {
        foreach ([null, new RouteSeries([
            RouteSeries::ELEVATIONS_ORIGINAL => [100, 120],
        ])] as $route) {
            $spec = $this->specification(new PowerChartFactory($this->translator)->create(
                $this->context($this->trackdata(), $route),
                new DistanceUnitSystem($this->translator),
                false
            ));

            $this->assertSame(['Power', 'Time', 'Distance'], array_column($spec['series'], 'name'));
            $this->assertSame([0, 1, 2], array_column($spec['series'], 'axis'));
            $this->assertSame('left', $spec['yAxes'][0]['position']);
            $this->assertArrayNotHasKey('route', $spec);
        }
    }

    public function testOriginalElevationsCanBeCollectedExplicitly(): void
    {
        $route = new RouteSeries([
            RouteSeries::ELEVATIONS_ORIGINAL => [10, 20, 30, 40],
            RouteSeries::ELEVATIONS_CORRECTED => [100, 120, 140, 160],
        ]);
        $data = new TrackChartData($this->translator);
        $collector = $data->elevation($this->context($this->trackdata(), $route), true);

        $this->assertInstanceOf(DataCollector::class, $collector);
        $this->assertSame([[10000, 15.0], [20000, 30.0], [30000, 40.0]], $data->points($collector));
    }

    public function testStandaloneTerrainChartSharesPowerElevationScalingAndShowsGradient(): void
    {
        $context = $this->context($this->trackdata(), new RouteSeries([
            RouteSeries::ELEVATIONS_ORIGINAL => [10, 20, 30, 40],
            RouteSeries::ELEVATIONS_CORRECTED => [100, 120, 140, 160],
        ]));
        $unit = new DistanceUnitSystem($this->translator);
        $chart = new TerrainChartFactory($this->translator)->create($context, $unit, true);
        $terrain = $this->specification($chart);
        $power = $this->specification(new PowerChartFactory($this->translator)->create($context, $unit, true));

        $this->assertSame('elevation_42', $chart->templateData()['css_id']);
        $this->assertSame(['Elevation', 'Gradient'], array_column($terrain['series'], 'name'));
        $this->assertSame($power['series'][0]['data'], $terrain['series'][0]['data']);
        $this->assertSame($power['yAxes'][0], $terrain['yAxes'][0]);
        $this->assertSame($power['series'][1]['data'], $terrain['series'][1]['data']);
        $this->assertArrayNotHasKey('auxiliary', $terrain['series'][1]);
        $this->assertSame('right', $terrain['yAxes'][1]['position']);
        $this->assertTrue($terrain['series'][1]['smooth']);
        $this->assertTrue($terrain['selection']);
    }

    public function testFlatElevationHasNonzeroAxisRangeAndNoGradientWithoutDistance(): void
    {
        $context = $this->context(new TrackSeries([
            TrackSeries::TIME => [0, 10, 20],
        ]), new RouteSeries([
            RouteSeries::ELEVATIONS_ORIGINAL => [100, 100, 100],
        ]));
        $spec = $this->specification(new TerrainChartFactory($this->translator)->create($context, new DistanceUnitSystem($this->translator), false));

        $this->assertSame(['Elevation'], array_column($spec['series'], 'name'));
        $this->assertLessThan(100.0, $spec['yAxes'][0]['min']);
        $this->assertGreaterThan(100.0, $spec['yAxes'][0]['max']);
        $this->assertSame([[10000, 100.0], [20000, 100.0]], $spec['series'][0]['data']);
    }

    public function testTerrainWithoutRouteDoesNotProduceAChart(): void
    {
        $chart = new TerrainChartFactory($this->translator)->create($this->context($this->trackdata()), new DistanceUnitSystem($this->translator), false);

        $this->assertNull($chart->templateData()['chart']);
    }

    public function testElevationAlgorithmsUseOriginalAndCorrectedProfilesAndOriginalSampleCoordinates(): void
    {
        $route = new RouteSeries([
            RouteSeries::ELEVATIONS_ORIGINAL => [10, 20, 30, 40],
            RouteSeries::ELEVATIONS_CORRECTED => [100, 120, 140, 160],
        ]);
        $chart = new TerrainChartFactory($this->translator)->createAlgorithms($this->context($this->trackdata(), $route), new DistanceUnitSystem($this->translator), 5);
        $spec = $this->specification($chart);

        $this->assertSame('elevation-algorithms_42', $chart->templateData()['css_id']);
        $this->assertSame(['Elevation', 'Original data', 'Threshold', 'Douglas-Peucker', 'Reumann-Witkam'], array_column($spec['series'], 'name'));
        $this->assertSame([[10000, 110.0], [20000, 140.0], [30000, 160.0]], $spec['series'][0]['data']);
        $this->assertSame([[10000, 15.0], [20000, 30.0], [30000, 40.0]], $spec['series'][1]['data']);
        $this->assertSame([[0, 100.0], [30000, 160.0]], $spec['series'][2]['data']);
        $this->assertSame($spec['series'][2]['data'], $spec['series'][3]['data']);
        $this->assertSame([[0, 100.0], [30000, 160.0]], $spec['series'][4]['data']);
        $this->assertSame([false, false, false, false, false], array_column($spec['series'], 'smooth'));
        $this->assertLessThanOrEqual(15.0, $spec['yAxes'][0]['min']);
        $this->assertGreaterThanOrEqual(160.0, $spec['yAxes'][0]['max']);
        $this->assertSame('m', $spec['yAxes'][0]['formatter']['unit']);
        $this->assertTrue($spec['selection']);
        $this->assertArrayNotHasKey('route', $spec);
    }

    public function testElevationAlgorithmsUseImperialDistanceAndElevationWithoutOriginalOverlay(): void
    {
        $context = $this->context($this->trackdata(), new RouteSeries([
            RouteSeries::ELEVATIONS_ORIGINAL => [100, 120, 140, 160],
        ]), timeAxis: false);
        $spec = $this->specification(new TerrainChartFactory($this->translator)->createAlgorithms(
            $context,
            new DistanceUnitSystem($this->translator, DistanceUnitSystem::IMPERIAL),
            5
        ));

        $this->assertSame(['Elevation', 'Threshold', 'Douglas-Peucker', 'Reumann-Witkam'], array_column($spec['series'], 'name'));
        $this->assertSame('mi', $spec['xAxis']['formatter']['unit']);
        $this->assertSame('ft', $spec['yAxes'][0]['formatter']['unit']);
        $this->assertSame([[0.0, 328.0], [0.3, 525.0]], $spec['series'][1]['data']);
        $this->assertSame($spec['series'][1]['data'], $spec['series'][2]['data']);
        $this->assertSame([[0.0, 328.0], [0.3, 525.0]], $spec['series'][3]['data']);
    }

    public function testElevationAlgorithmsRejectMisalignedTrackdata(): void
    {
        $context = $this->context($this->trackdata(), new RouteSeries([
            RouteSeries::ELEVATIONS_ORIGINAL => [100, 120],
        ]));
        $chart = new TerrainChartFactory($this->translator)->createAlgorithms($context, new DistanceUnitSystem($this->translator), 5);

        $this->assertNull($chart->templateData()['chart']);
    }

    public function testMissingPowerDoesNotProduceAChart(): void
    {
        $chart = new PowerChartFactory($this->translator)->create(
            $this->context(new TrackSeries([])),
            new DistanceUnitSystem($this->translator),
            false
        );

        $this->assertNull($chart->templateData()['chart']);
    }

    public function testPowerAndTerrainSeriesFollowAccountAxisPreferences(): void
    {
        $trackdata = $this->trackdata();
        $route = new RouteSeries([
            RouteSeries::ELEVATIONS_ORIGINAL => [10, 20, 30, 40],
            RouteSeries::ELEVATIONS_CORRECTED => [100, 120, 140, 160],
        ]);
        $power = new PowerChartFactory($this->translator);
        $terrain = new TerrainChartFactory($this->translator);
        $unit = new DistanceUnitSystem($this->translator);

        foreach ([true, false, true] as $timeAxis) {
            $context = $this->context($trackdata, $route, $timeAxis);
            $powerSpec = $this->specification($power->create($context, $unit, false));
            $terrainSpec = $this->specification($terrain->create($context, $unit, false));
            $expected = $timeAxis ? [10000, 20000, 30000] : [0.1, 0.2, 0.3];

            $this->assertSame(['Elevation', 'Gradient', 'Power', 'Time', 'Distance'], array_column($powerSpec['series'], 'name'));
            $this->assertSame(['Elevation', 'Gradient'], array_column($terrainSpec['series'], 'name'));

            foreach ([...$powerSpec['series'], ...$terrainSpec['series']] as $series) {
                $this->assertSame($expected, array_column($series['data'], 0));
            }

            $this->assertSame($powerSpec['series'][0]['data'], $terrainSpec['series'][0]['data']);
            $this->assertSame($powerSpec['series'][1]['data'], $terrainSpec['series'][1]['data']);
        }
    }

    private function trackdata(): TrackSeries
    {
        return new TrackSeries([
            TrackSeries::TIME => [0, 10, 20, 30],
            TrackSeries::DISTANCE => [0, 0.1, 0.2, 0.3],
            TrackSeries::POWER => [100, 200, null, 0],
        ]);
    }

    private function context(TrackSeries $trackdata, ?RouteSeries $route = null, bool $timeAxis = true): ActivityPresentationContext
    {
        $context = $this->createStub(ActivityPresentationContext::class);
        $context->method('activity')->willReturn(new ActivityDetails([
            'id' => 42,
        ], $this->translator));

        $configuration = new RunalyzeConfigurationList($this->translator, [
            'activity-view.TRAINING_PLOT_PRECISION' => '200points',
            'activity-view.TRAINING_PLOT_XAXIS_TIME' => $timeAxis ? 'true' : 'false',
        ]);
        $context->method('configuration')->willReturn($configuration);
        $context->method('activityPlotSettings')->willReturn($configuration->getActivityView());
        $context->method('trackdata')->willReturn($trackdata);
        $context->method('hasTrackdata')->willReturn(! $trackdata->isEmpty());
        $context->method('hasRoute')->willReturn($route instanceof RouteSeries);

        if ($route instanceof RouteSeries) {
            $context->method('route')->willReturn($route);
        }

        return $context;
    }

    /**
     * @return array<string, mixed>
     */
    private function specification(ActivityChart $chart): array
    {
        $data = $chart->templateData()['chart'];
        $this->assertNotNull($data);

        return json_decode($data['specification'], true, flags: JSON_THROW_ON_ERROR);
    }
}
