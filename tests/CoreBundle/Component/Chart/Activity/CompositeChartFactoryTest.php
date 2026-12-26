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
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\CompositeChartFactory;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\PaceChartFactory;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\HeartRateUnit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\PaceAxisType;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Runalyze\Bundle\CoreBundle\Component\Sport\SportDetails;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class CompositeChartFactoryTest extends TestCase
{
    private FakeTranslator $translator;

    private CompositeChartFactory $factory;

    protected function setUp(): void
    {
        $this->translator = new FakeTranslator();
        $this->factory = new CompositeChartFactory($this->translator);
    }

    public function testPaceAndHeartRateShareTheConfiguredPaceAxisWithGap(): void
    {
        $context = $this->context($this->trackdata(), $this->route());
        $chart = $this->chart($context, false);
        $spec = $this->specification($chart);

        $this->assertSame('pacehr_42', $chart->templateData()['css_id']);
        $this->assertSame(['Pace', 'Heartrate', 'Grade adjusted pace (beta)'], array_column($spec['series'], 'name'));
        $this->assertSame([0, 1, 0], array_column($spec['series'], 'axis'));
        $this->assertCount(2, $spec['yAxes']);
        $this->assertSame('reciprocal', $spec['yAxes'][0]['transform']);
        $this->assertSame(240000, $spec['yAxes'][0]['min']);
        $this->assertSame(600000, $spec['yAxes'][0]['max']);
        $this->assertSame('bpm', $spec['yAxes'][1]['formatter']['unit']);
        $this->assertSame([], $spec['series'][1]['annotations']);
        $this->assertFalse($spec['series'][2]['visible']);
        $this->assertTrue($spec['selection']);
        $this->assertSame([
            'activityId' => 42,
            'mode' => 'time',
            'distanceByTime' => [[10000, 0.1], [20000, 0.2], [30000, 0.3]],
        ], $spec['route']);
    }

    public function testCollectionRetainsFourIndependentAxesAndInitiallyHiddenGradientAndGap(): void
    {
        $context = $this->context($this->trackdata(), $this->route());
        $chart = $this->chart($context, true);
        $spec = $this->specification($chart);

        $this->assertSame('pacehrelevation_42', $chart->templateData()['css_id']);
        $this->assertSame(['Elevation', 'Gradient', 'Heartrate', 'Pace', 'Grade adjusted pace (beta)'], array_column($spec['series'], 'name'));
        $this->assertSame([0, 1, 2, 3, 3], array_column($spec['series'], 'axis'));
        $this->assertSame(['left', 'right', 'right', 'right'], array_column($spec['yAxes'], 'position'));
        $this->assertSame([0, 0, 55, 110], array_column($spec['yAxes'], 'offset'));
        $this->assertSame('m', $spec['yAxes'][0]['formatter']['unit']);
        $this->assertSame('%', $spec['yAxes'][1]['formatter']['unit']);
        $this->assertSame('bpm', $spec['yAxes'][2]['formatter']['unit']);
        $this->assertSame('reciprocal', $spec['yAxes'][3]['transform']);
        $this->assertSame([[10000, 110.0], [20000, 140.0], [30000, 160.0]], $spec['series'][0]['data']);
        $this->assertFalse($spec['series'][1]['visible']);
        $this->assertFalse($spec['series'][4]['visible']);
        $this->assertArrayNotHasKey('auxiliary', $spec['series'][1]);
        $this->assertCount(4, $spec['series'][2]['markings']);
        $this->assertSame([], $spec['series'][2]['annotations']);

        $pace = $this->specification(new PaceChartFactory($this->translator)->create(
            $context,
            new DistanceUnitSystem($this->translator),
            false,
            PaceAxisType::AS_SPEED,
            false,
            240,
            600
        ));
        $this->assertSame($pace['series'][0]['data'], $spec['series'][3]['data']);
        $this->assertSame($pace['series'][2]['data'], $spec['series'][4]['data']);
    }

    public function testCollectionWithoutTerrainKeepsPaceAndHeartRateOnTheirOwnAxes(): void
    {
        $spec = $this->specification($this->chart($this->context($this->trackdata()), true));

        $this->assertSame(['Heartrate', 'Pace'], array_column($spec['series'], 'name'));
        $this->assertSame([0, 1], array_column($spec['series'], 'axis'));
        $this->assertSame('bpm', $spec['yAxes'][0]['formatter']['unit']);
        $this->assertSame('reciprocal', $spec['yAxes'][1]['transform']);
        $this->assertArrayNotHasKey('route', $spec);
    }

    public function testMissingHeartRateDoesNotAllocateAnUnusedAxis(): void
    {
        $trackdata = new TrackSeries([
            TrackSeries::TIME => [0, 10, 20, 30],
            TrackSeries::DISTANCE => [0, 0.1, 0.2, 0.3],
        ]);
        $spec = $this->specification($this->chart($this->context($trackdata, $this->route()), true));

        $this->assertSame(['Elevation', 'Gradient', 'Pace', 'Grade adjusted pace (beta)'], array_column($spec['series'], 'name'));
        $this->assertSame([0, 1, 2, 2], array_column($spec['series'], 'axis'));
        $this->assertCount(3, $spec['yAxes']);
        $this->assertSame('reciprocal', $spec['yAxes'][2]['transform']);
    }

    public function testHeartRateOnlyChartDoesNotRequirePaceOrTerrain(): void
    {
        $trackdata = new TrackSeries([
            TrackSeries::TIME => [0, 10, 20],
            TrackSeries::HEARTRATE => [120, 130, 140],
        ]);
        $spec = $this->specification($this->chart($this->context($trackdata), false));

        $this->assertSame(['Heartrate'], array_column($spec['series'], 'name'));
        $this->assertSame([0], array_column($spec['series'], 'axis'));
        $this->assertCount(1, $spec['yAxes']);
        $this->assertSame('bpm', $spec['yAxes'][0]['formatter']['unit']);
    }

    public function testHiddenMapOmitsRouteSynchronizationButKeepsTerrain(): void
    {
        $spec = $this->specification($this->chart($this->context($this->trackdata(), $this->route(), true), true));

        $this->assertArrayNotHasKey('route', $spec);
        $this->assertSame('Elevation', $spec['series'][0]['name']);
        $this->assertSame('Gradient', $spec['series'][1]['name']);
    }

    public function testEmptyActivityDoesNotProduceAChart(): void
    {
        $chart = $this->chart($this->context(new TrackSeries([])), true);

        $this->assertNull($chart->templateData()['chart']);
    }

    public function testCompositeSeriesAndRouteUseTheSameAccountAxis(): void
    {
        $trackdata = $this->trackdata();
        $route = $this->route();
        $time = new RunalyzeConfigurationList($this->translator, [
            'activity-view.TRAINING_PLOT_PRECISION' => '200points',
            'activity-view.TRAINING_PLOT_XAXIS_TIME' => 'true',
        ]);
        $distance = new RunalyzeConfigurationList($this->translator, [
            'activity-view.TRAINING_PLOT_PRECISION' => '200points',
            'activity-view.TRAINING_PLOT_XAXIS_TIME' => 'false',
        ]);

        foreach ([$time, $distance, $time] as $configuration) {
            $spec = $this->specification($this->chart($this->context($trackdata, $route, configuration: $configuration), true));
            $expected = $configuration === $time ? [10000, 20000, 30000] : [0.1, 0.2, 0.3];

            $this->assertCount(5, $spec['series']);
            foreach ($spec['series'] as $series) {
                $this->assertSame($expected, array_column($series['data'], 0));
            }

            $this->assertSame($configuration === $time ? 'time' : 'distance', $spec['route']['mode']);
            if ($configuration === $time) {
                $this->assertSame($expected, array_column($spec['route']['distanceByTime'], 0));
            } else {
                $this->assertArrayNotHasKey('distanceByTime', $spec['route']);
            }
        }
    }

    private function chart(ActivityPresentationContext $context, bool $withElevation): ActivityChart
    {
        $unit = new HeartRateUnit($this->translator);
        $unit->set(HeartRateUnit::BPM);

        return $this->factory->create(
            $context,
            new DistanceUnitSystem($this->translator),
            $unit,
            200,
            40,
            false,
            PaceAxisType::AS_SPEED,
            false,
            $withElevation,
            240,
            600
        );
    }

    private function trackdata(): TrackSeries
    {
        return new TrackSeries([
            TrackSeries::TIME => [0, 10, 20, 30],
            TrackSeries::DISTANCE => [0, 0.1, 0.2, 0.3],
            TrackSeries::HEARTRATE => [120, 130, 140, 150],
        ]);
    }

    private function route(): RouteSeries
    {
        return new RouteSeries([
            RouteSeries::GEOHASHES => ['u1xjhxf507s1', 'u1xjhxf6b7s9', 'u1xjhxfd8jyw', 'u1xjhxfdx0cw'],
            RouteSeries::ELEVATIONS_ORIGINAL => [10, 20, 30, 40],
            RouteSeries::ELEVATIONS_CORRECTED => [100, 120, 140, 160],
        ]);
    }

    private function context(TrackSeries $trackdata, ?RouteSeries $route = null, bool $hideMap = false, ?RunalyzeConfigurationList $configuration = null): ActivityPresentationContext
    {
        $context = $this->createStub(ActivityPresentationContext::class);
        $context->method('activity')->willReturn(new ActivityDetails([
            'id' => 42,
        ], $this->translator));

        $configuration ??= new RunalyzeConfigurationList($this->translator, [
            'activity-view.TRAINING_PLOT_PRECISION' => '200points',
            'activity-view.TRAINING_PLOT_XAXIS_TIME' => 'true',
        ]);
        $context->method('configuration')->willReturn($configuration);
        $context->method('activityPlotSettings')->willReturn($configuration->getActivityView());
        $context->method('sport')->willReturn(new SportDetails(paceUnit: PaceUnit::SecondsPerKilometer, internalSport: InternalSport::Running));
        $context->method('trackdata')->willReturn($trackdata);
        $context->method('hasTrackdata')->willReturn(! $trackdata->isEmpty());
        $context->method('hasRoute')->willReturn($route instanceof RouteSeries);
        $context->method('hideMap')->willReturn($hideMap);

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
