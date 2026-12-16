<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Chart\Activity;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\ActivityChart;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollector;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\TrackMetricChartFactory;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Data\Cadence\General;
use Runalyze\Data\Cadence\Running;
use Runalyze\Model\Activity\Entity as Activity;
use Runalyze\Model\Swimdata\Entity as Swimdata;
use Runalyze\Model\Trackdata\Entity as Trackdata;
use Runalyze\Parameter\Application\DistanceUnitSystem;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class TrackMetricChartFactoryTest extends TestCase
{
    private FakeTranslator $translator;

    protected function setUp(): void
    {
        $this->translator = new FakeTranslator();
    }

    public function testRunningCadencePreservesGapsAndUsesRecordedAverage(): void
    {
        $chart = new TrackMetricChartFactory($this->translator)->createCadence(
            42,
            $this->collector(DataCollector::X_AXIS_TIME, [
                1000 => 93,
                2000 => null,
                3000 => 75.9,
                4000 => 0,
            ]),
            new Running(translator: $this->translator),
            88,
            new DistanceUnitSystem(translator: $this->translator),
            $this->collector(DataCollector::X_AXIS_TIME, [
                1000 => 0.1,
                2000 => 0.2,
            ])
        );

        $spec = $this->specification($chart);
        $this->assertSame('cadence_42', $chart->templateData()['css_id']);
        $this->assertSame([[1000, 186.0], [2000, null], [3000, 150.0], [4000, 0.0]], $spec['series'][0]['data']);
        $this->assertSame('spm', $spec['yAxes'][0]['formatter']['unit']);
        $this->assertSame('scatter', $spec['series'][0]['type']);
        $this->assertSame([185, 173, 162, 151], array_column($spec['series'][0]['pointColorThresholds'], 'above'));
        $this->assertEqualsWithDelta(176.0, $spec['series'][0]['markings'][0]['from'], PHP_FLOAT_EPSILON);
        $this->assertSame('avg: 176 spm', $spec['series'][0]['annotations'][0]['text']);
        $this->assertSame([[1000, 0.1], [2000, 0.2]], $spec['route']['distanceByTime']);
        $this->assertTrue($spec['selection']);
    }

    public function testCyclingCadenceHasNoRunningThresholdsAndUsesAvailableValuesForAverage(): void
    {
        $chart = new TrackMetricChartFactory($this->translator)->createCadence(
            42,
            $this->collector(DataCollector::X_AXIS_DISTANCE, [
                '0.5' => 80,
                '1.5' => null,
                '2.5' => 100,
            ]),
            new General(translator: $this->translator),
            null,
            new DistanceUnitSystem(DistanceUnitSystem::IMPERIAL, $this->translator)
        );

        $spec = $this->specification($chart);
        $this->assertSame([[0.5, 80.0], [1.5, null], [2.5, 100.0]], $spec['series'][0]['data']);
        $this->assertSame('rpm', $spec['yAxes'][0]['formatter']['unit']);
        $this->assertSame('mi', $spec['xAxis']['formatter']['unit']);
        $this->assertSame([], $spec['series'][0]['pointColorThresholds']);
        $this->assertEqualsWithDelta(90.0, $spec['series'][0]['markings'][0]['from'], PHP_FLOAT_EPSILON);
        $this->assertArrayNotHasKey('route', $spec);
    }

    public function testStrideLengthConvertsMeasurementsAndRecordedAverageToMeters(): void
    {
        $spec = $this->specification(new TrackMetricChartFactory($this->translator)->createStrideLength(
            42,
            $this->collector(DataCollector::X_AXIS_INDEX, [100, 120, null]),
            110,
            new DistanceUnitSystem(translator: $this->translator)
        ));

        $this->assertSame([[0, 1.0], [1, 1.2], [2, null]], $spec['series'][0]['data']);
        $this->assertSame('m', $spec['yAxes'][0]['formatter']['unit']);
        $this->assertFalse($spec['xAxis']['show']);
        $this->assertEqualsWithDelta(1.1, $spec['series'][0]['markings'][0]['from'], PHP_FLOAT_EPSILON);
    }

    public function testImperialStrideLengthConvertsAverageAndMeasurementsToFeet(): void
    {
        $spec = $this->specification(new TrackMetricChartFactory($this->translator)->createStrideLength(
            42,
            $this->collector(DataCollector::X_AXIS_TIME, [120]),
            100,
            new DistanceUnitSystem(DistanceUnitSystem::IMPERIAL, $this->translator)
        ));

        $this->assertSame('ft', $spec['yAxes'][0]['formatter']['unit']);
        $this->assertEqualsWithDelta(3.937008, $spec['series'][0]['data'][0][1], 0.000001);
        $this->assertEqualsWithDelta(3.28, $spec['series'][0]['markings'][0]['from'], PHP_FLOAT_EPSILON);
    }

    public function testRespirationRatePreservesGapsAndAnnotatesActualExtrema(): void
    {
        $spec = $this->specification(new TrackMetricChartFactory($this->translator)->createRespirationRate(
            42,
            $this->collector(DataCollector::X_AXIS_TIME, [
                1000 => 12.5,
                2000 => null,
                3000 => 20.5,
            ]),
            new DistanceUnitSystem(translator: $this->translator),
            true
        ));

        $this->assertSame([[1000, 12.5], [2000, null], [3000, 20.5]], $spec['series'][0]['data']);
        $this->assertSame('brpm', $spec['yAxes'][0]['formatter']['unit']);
        $this->assertSame('line', $spec['series'][0]['type']);
        $this->assertTrue($spec['series'][0]['smooth']);
        $this->assertEqualsWithDelta(16.5, $spec['series'][0]['markings'][0]['from'], PHP_FLOAT_EPSILON);
        $this->assertSame([
            'x' => 3000,
            'y' => 20.5,
            'text' => '21brpm',
        ], $spec['series'][0]['annotations'][1]);
        $this->assertSame([
            'x' => 1000,
            'y' => 12.5,
            'text' => '13brpm',
        ], $spec['series'][0]['annotations'][2]);
    }

    public function testVerticalRatioConvertsTenthsOfPercentAndRetainsThresholdBoundaries(): void
    {
        $chart = new TrackMetricChartFactory($this->translator)->createVerticalRatio(
            42,
            $this->collector(DataCollector::X_AXIS_INDEX, [61, 74, 86, 101, 0, null]),
            80,
            new DistanceUnitSystem(translator: $this->translator)
        );
        $spec = $this->specification($chart);

        $this->assertSame('verticalRatio_42', $chart->templateData()['css_id']);
        $this->assertSame('%', $spec['yAxes'][0]['formatter']['unit']);
        $this->assertSame('scatter', $spec['series'][0]['type']);
        foreach ([6.1, 7.4, 8.6, 10.1] as $index => $expected) {
            $this->assertEqualsWithDelta($expected, $spec['series'][0]['data'][$index][1], 0.000001);
        }

        $this->assertSame([[4, null], [5, null]], array_slice($spec['series'][0]['data'], 4));
        $this->assertSame([10.1, 8.6, 7.4, 6.1], array_column($spec['series'][0]['pointColorThresholds'], 'above'));
        $this->assertSame(['#E74C3C', '#E67E22', '#27AE60', '#2980B9'], array_column($spec['series'][0]['pointColorThresholds'], 'color'));
        $this->assertSame('#8E44AD', $spec['series'][0]['pointColorFallback']);
        $this->assertEqualsWithDelta(8.0, $spec['series'][0]['markings'][0]['from'], PHP_FLOAT_EPSILON);
    }

    public function testVerticalOscillationConvertsMillimetersAndExplicitlyTruncatesFractionalSamples(): void
    {
        $spec = $this->specification(new TrackMetricChartFactory($this->translator)->createVerticalOscillation(
            42,
            $this->collector(DataCollector::X_AXIS_INDEX, [67, 83.9, null, 0]),
            90,
            new DistanceUnitSystem(DistanceUnitSystem::IMPERIAL, $this->translator)
        ));

        $this->assertSame('cm', $spec['yAxes'][0]['formatter']['unit']);
        $this->assertEqualsWithDelta(6.7, $spec['series'][0]['data'][0][1], 0.000001);
        $this->assertEqualsWithDelta(8.3, $spec['series'][0]['data'][1][1], 0.000001);
        $this->assertSame([[2, null], [3, 0.0]], array_slice($spec['series'][0]['data'], 2));
        $this->assertSame([11.8, 10.0, 8.3, 6.7], array_column($spec['series'][0]['pointColorThresholds'], 'above'));
        $this->assertSame('#8E44AD', $spec['series'][0]['pointColorFallback']);
        $this->assertEqualsWithDelta(9.0, $spec['series'][0]['markings'][0]['from'], PHP_FLOAT_EPSILON);
    }

    public function testGroundContactKeepsMillisecondsAndLowerIsBetterThresholds(): void
    {
        $spec = $this->specification(new TrackMetricChartFactory($this->translator)->createGroundContact(
            42,
            $this->collector(DataCollector::X_AXIS_TIME, [
                1000 => 208,
                2000 => null,
                3000 => 305,
            ]),
            null,
            new DistanceUnitSystem(translator: $this->translator)
        ));

        $this->assertSame([[1000, 208.0], [2000, null], [3000, 305.0]], $spec['series'][0]['data']);
        $this->assertSame('ms', $spec['yAxes'][0]['formatter']['unit']);
        $this->assertSame([305, 272, 240, 208], array_column($spec['series'][0]['pointColorThresholds'], 'above'));
        $this->assertSame('#8E44AD', $spec['series'][0]['pointColorFallback']);
        $this->assertEqualsWithDelta(257.0, $spec['series'][0]['markings'][0]['from'], PHP_FLOAT_EPSILON);
    }

    public function testGroundContactBalancePreservesAsymmetricThresholdsAndFractionalAxisInterval(): void
    {
        $spec = $this->specification(new TrackMetricChartFactory($this->translator)->createGroundContactBalance(
            42,
            $this->collector(DataCollector::X_AXIS_INDEX, [4770, 4920, 5070, 5220, 0, null]),
            5030,
            new DistanceUnitSystem(translator: $this->translator)
        ));

        $this->assertSame('%', $spec['yAxes'][0]['formatter']['unit']);
        $this->assertEqualsWithDelta(0.2, $spec['yAxes'][0]['minInterval'], PHP_FLOAT_EPSILON);
        foreach ([47.7, 49.2, 50.7, 52.2] as $index => $expected) {
            $this->assertEqualsWithDelta($expected, $spec['series'][0]['data'][$index][1], 0.000001);
        }

        $this->assertSame([[4, null], [5, null]], array_slice($spec['series'][0]['data'], 4));
        $this->assertSame([52.2, 50.7, 49.2, 47.7], array_column($spec['series'][0]['pointColorThresholds'], 'above'));
        $this->assertSame(['#E74C3C', '#E67E22', '#27AE60', '#E67E22'], array_column($spec['series'][0]['pointColorThresholds'], 'color'));
        $this->assertSame('#E74C3C', $spec['series'][0]['pointColorFallback']);
        $this->assertEqualsWithDelta(50.3, $spec['series'][0]['markings'][0]['from'], PHP_FLOAT_EPSILON);
    }

    /**
     * @param list<float> $expected
     */
    #[DataProvider('swimmingMetrics')]
    public function testSwimmingUsesExistingLaneCollectorAndAverage(
        string $key,
        string $label,
        string $unit,
        array $expected,
        float $average
    ): void {
        $trackdata = new Trackdata([
            Trackdata::TIME => [20, 42, 66, 92],
        ], $this->translator);
        $swimdata = new Swimdata([
            Swimdata::STROKE => [20, 22, 24, 26],
            Swimdata::POOL_LENGTH => 2500,
        ], $this->translator);
        $swimdata->fillDistanceArray($trackdata);
        $swimdata->fillSwolfArray($trackdata);

        $context = $this->swimmingContext($trackdata, $swimdata);

        $chart = new TrackMetricChartFactory($this->translator)->createSwimming($context, $key, new DistanceUnitSystem(translator: $this->translator));
        $spec = $this->specification($chart);

        $this->assertSame($key . '_42', $chart->templateData()['css_id']);
        $this->assertSame($label, $spec['series'][0]['name']);
        $this->assertSame($unit, $spec['yAxes'][0]['formatter']['unit']);
        $this->assertSame([[42000, $expected[0]], [66000, $expected[1]], [92000, $expected[2]]], $spec['series'][0]['data']);
        $this->assertEqualsWithDelta($average, $spec['series'][0]['markings'][0]['from'], PHP_FLOAT_EPSILON);
        $this->assertSame('scatter', $spec['series'][0]['type']);
        $this->assertFalse($spec['series'][0]['smooth']);
        $this->assertTrue($spec['selection']);
        $this->assertFalse($spec['showLegend']);
        $this->assertArrayNotHasKey('route', $spec);
    }

    /**
     * @return iterable<string, array{string, string, string, list<float>, float}>
     */
    public static function swimmingMetrics(): iterable
    {
        yield 'stroke' => [Swimdata::STROKE, 'Stroke', 'strokes', [21.0, 24.0, 26.0], 24.0];
        yield 'swolf' => [Swimdata::SWOLF, 'Swolf', '', [42.0, 48.0, 52.0], 49.0];
        yield 'swolf cycles' => [Swimdata::SWOLFCYCLES, 'Swolf', '', [31.5, 36.0, 39.0], 36.0];
    }

    public function testSwimmingUsesPreferredDistanceUnitWhenDistanceAxisIsConfigured(): void
    {
        $trackdata = new Trackdata([
            Trackdata::TIME => [20, 42, 66, 92],
            Trackdata::DISTANCE => [0.025, 0.05, 0.075, 0.1],
        ], $this->translator);
        $swimdata = new Swimdata([
            Swimdata::STROKE => [20, 22, 24, 26],
        ], $this->translator);
        $spec = $this->specification(new TrackMetricChartFactory($this->translator)->createSwimming(
            $this->swimmingContext($trackdata, $swimdata, timeAxis: false),
            Swimdata::STROKE,
            new DistanceUnitSystem(DistanceUnitSystem::IMPERIAL, $this->translator)
        ));

        $this->assertSame([[0.05, 21.0], [0.075, 24.0], [0.1, 26.0]], $spec['series'][0]['data']);
        $this->assertSame('mi', $spec['xAxis']['formatter']['unit']);
    }

    public function testSwimmingRejectsMissingOrMisalignedData(): void
    {
        $trackdata = new Trackdata([
            Trackdata::TIME => [20, 42, 66, 92],
        ], $this->translator);
        $swimdata = new Swimdata([
            Swimdata::STROKE => [20, 22],
        ], $this->translator);
        $factory = new TrackMetricChartFactory($this->translator);
        $distanceUnit = new DistanceUnitSystem(translator: $this->translator);

        $this->assertNull($factory->createSwimming($this->swimmingContext($trackdata, $swimdata), Swimdata::STROKE, $distanceUnit)->templateData()['chart']);
        $this->assertNull($factory->createSwimming($this->swimmingContext($trackdata, new Swimdata([], $this->translator)), Swimdata::STROKE, $distanceUnit)->templateData()['chart']);
        $this->assertNull($factory->createSwimming($this->swimmingContext(new Trackdata([], $this->translator), $swimdata), Swimdata::STROKE, $distanceUnit)->templateData()['chart']);
        $this->assertNull($factory->createSwimming($this->swimmingContext($trackdata, $swimdata), Swimdata::SWOLF, $distanceUnit)->templateData()['chart']);
    }

    public function testUnknownSwimmingMetricThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Unknown swimming metric: invalid');

        new TrackMetricChartFactory($this->translator)->createSwimming($this->swimmingContext(new Trackdata([], $this->translator), new Swimdata([], $this->translator)), 'invalid', new DistanceUnitSystem(translator: $this->translator));
    }

    public function testSwimmingMetricsFollowAccountAxisPreferences(): void
    {
        $trackdata = new Trackdata([
            Trackdata::TIME => [20, 42, 66, 92],
            Trackdata::DISTANCE => [0.025, 0.05, 0.075, 0.1],
        ], $this->translator);
        $swimdata = new Swimdata([
            Swimdata::STROKE => [20, 22, 24, 26],
        ], $this->translator);
        $swimdata->fillSwolfArray($trackdata);

        $factory = new TrackMetricChartFactory($this->translator);
        $unit = new DistanceUnitSystem(translator: $this->translator);

        foreach ([true, false, true] as $timeAxis) {
            $context = $this->swimmingContext($trackdata, $swimdata, $timeAxis);
            $expected = $timeAxis ? [42000, 66000, 92000] : [0.05, 0.075, 0.1];

            foreach ([Swimdata::STROKE, Swimdata::SWOLF, Swimdata::SWOLFCYCLES] as $key) {
                $spec = $this->specification($factory->createSwimming($context, $key, $unit));

                $this->assertSame($expected, array_column($spec['series'][0]['data'], 0));
            }
        }
    }

    private function swimmingContext(Trackdata $trackdata, Swimdata $swimdata, bool $timeAxis = true): ActivityPresentationContext
    {
        $context = $this->createStub(ActivityPresentationContext::class);
        $context->method('activity')->willReturn(new Activity([
            'id' => 42,
            Activity::SWOLF => 49,
        ], $this->translator));

        $configuration = new RunalyzeConfigurationList($this->translator, [
            'activity-view.TRAINING_PLOT_PRECISION' => '200points',
            'activity-view.TRAINING_PLOT_XAXIS_TIME' => $timeAxis ? 'true' : 'false',
        ]);
        $context->method('configuration')->willReturn($configuration);
        $context->method('activityPlotSettings')->willReturn($configuration->getActivityView());
        $context->method('trackdata')->willReturn($trackdata);
        $context->method('swimdata')->willReturn($swimdata);
        $context->method('hasTrackdata')->willReturn(! $trackdata->isEmpty());
        $context->method('hasSwimdata')->willReturn(true);
        $context->method('hasRoute')->willReturn(false);

        return $context;
    }

    public function testMissingMeasurementsProduceNoChart(): void
    {
        $chart = new TrackMetricChartFactory($this->translator)->createRespirationRate(
            42,
            $this->collector(DataCollector::X_AXIS_INDEX, [null, INF]),
            new DistanceUnitSystem(translator: $this->translator),
            false
        );

        $this->assertNull($chart->templateData()['chart']);
    }

    /**
     * @param array<int|string, int|float|null> $data
     */
    private function collector(int $axis, array $data): DataCollector
    {
        $collector = $this->createStub(DataCollector::class);
        $collector->method('xAxis')->willReturn($axis);
        $collector->method('data')->willReturn($data);

        return $collector;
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
