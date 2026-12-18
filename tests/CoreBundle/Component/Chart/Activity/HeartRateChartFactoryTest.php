<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Chart\Activity;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\ActivityChart;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\HeartRateChartFactory;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\HeartRateUnit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Model\Activity\Entity as Activity;
use Runalyze\Model\Trackdata\Entity as Trackdata;
use Runalyze\Parameter\Application\DistanceUnitSystem;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class HeartRateChartFactoryTest extends TestCase
{
    private FakeTranslator $translator;

    protected function setUp(): void
    {
        $this->translator = new FakeTranslator();
    }

    public function testBpmChartPreservesLeadingGapsAndDoesNotMutateMeasurements(): void
    {
        $trackdata = new Trackdata([
            Trackdata::TIME => [0, 1, 2, 3, 4, 5],
            Trackdata::HEARTRATE => [0, 0, 120, 0, null, 150],
        ], $this->translator);
        $original = $trackdata->get(Trackdata::HEARTRATE);
        $chart = new HeartRateChartFactory($this->translator)->create(
            $this->context($trackdata, 135),
            $this->unit(HeartRateUnit::BPM),
            200,
            40,
            new DistanceUnitSystem(translator: $this->translator),
            true
        );
        $spec = $this->specification($chart);

        $this->assertSame('heartrate_42', $chart->templateData()['css_id']);
        $this->assertSame([[1000, null], [2000, 120.0], [3000, 120.0], [4000, 120.0], [5000, 150.0]], $spec['series'][0]['data']);
        $this->assertSame('bpm', $spec['yAxes'][0]['formatter']['unit']);
        $this->assertEqualsWithDelta(120.0, $spec['yAxes'][0]['min'], PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(200.0, $spec['yAxes'][0]['max'], PHP_FLOAT_EPSILON);
        $this->assertSame([200, 180, 160, 140], array_column(array_slice($spec['series'][0]['markings'], 0, 4), 'from'));
        $this->assertSame([180, 160, 140, 120], array_column(array_slice($spec['series'][0]['markings'], 0, 4), 'to'));
        $this->assertEqualsWithDelta(135.0, $spec['series'][0]['markings'][4]['from'], PHP_FLOAT_EPSILON);
        $this->assertSame('avg: 135 bpm', $spec['series'][0]['annotations'][0]['text']);
        $this->assertTrue($spec['series'][0]['smooth']);
        $this->assertTrue($spec['selection']);
        $this->assertArrayNotHasKey('route', $spec);
        $this->assertSame($original, $trackdata->get(Trackdata::HEARTRATE));
    }

    #[DataProvider('percentageUnits')]
    public function testPercentageModesAndInvalidConfigurationFallback(
        string $mode,
        ?int $maximum,
        ?int $resting,
        string $expectedUnit,
        float $expectedValue,
        float $expectedAverage,
        int $expectedZones
    ): void {
        $trackdata = new Trackdata([
            Trackdata::TIME => [0, 1, 2],
            Trackdata::HEARTRATE => [100, 140, 180],
        ], $this->translator);
        $chart = new HeartRateChartFactory($this->translator)->create(
            $this->context($trackdata, 150),
            $this->unit($mode),
            $maximum,
            $resting,
            new DistanceUnitSystem(translator: $this->translator),
            false
        );
        $spec = $this->specification($chart);

        $this->assertSame($expectedUnit, $spec['yAxes'][0]['formatter']['unit']);
        $this->assertEqualsWithDelta($expectedValue, $spec['series'][0]['data'][0][1], 0.000001);
        $this->assertCount($expectedZones + 1, $spec['series'][0]['markings']);
        $this->assertEqualsWithDelta($expectedAverage, $spec['series'][0]['markings'][$expectedZones]['from'], PHP_FLOAT_EPSILON);
        $this->assertFalse($spec['series'][0]['smooth']);
    }

    /**
     * @return iterable<string, array{string, int|null, int|null, string, float, float, int}>
     */
    public static function percentageUnits(): iterable
    {
        yield 'maximum' => [HeartRateUnit::HRMAX, 200, 40, '%', 70.0, 75.0, 4];
        yield 'reserve' => [HeartRateUnit::HRRESERVE, 200, 40, '%', 62.5, 69.0, 4];
        yield 'missing resting rate' => [HeartRateUnit::HRRESERVE, 200, null, '%', 70.0, 75.0, 4];
        yield 'invalid reserve' => [HeartRateUnit::HRRESERVE, 200, 200, '%', 70.0, 75.0, 4];
        yield 'missing maximum' => [HeartRateUnit::HRMAX, null, 40, 'bpm', 140.0, 150.0, 0];
        yield 'zero maximum' => [HeartRateUnit::HRMAX, 0, 40, 'bpm', 140.0, 150.0, 0];
    }

    public function testMeasurementsAboveConfiguredMaximumRemainVisible(): void
    {
        $spec = $this->specification(new HeartRateChartFactory($this->translator)->create(
            $this->context(new Trackdata([
                Trackdata::TIME => [0, 1, 2],
                Trackdata::HEARTRATE => [180, 200, 210],
            ], $this->translator)),
            $this->unit(HeartRateUnit::BPM),
            190,
            40,
            new DistanceUnitSystem(translator: $this->translator),
            false
        ));

        $this->assertEqualsWithDelta(210.0, $spec['yAxes'][0]['max'], PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(190.0, $spec['series'][0]['markings'][0]['from'], PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(205.0, $spec['series'][0]['markings'][4]['from'], PHP_FLOAT_EPSILON);
    }

    public function testCombinedSeriesRetainsZonesWithoutAverageAnnotation(): void
    {
        $definition = new HeartRateChartFactory($this->translator)->heartRate(
            $this->context(new Trackdata([
                Trackdata::TIME => [0, 1],
                Trackdata::HEARTRATE => [100, 140],
            ], $this->translator)),
            $this->unit(HeartRateUnit::HRMAX),
            200,
            40,
            false
        );

        $this->assertNotNull($definition);
        $this->assertCount(4, $definition['series']['markings']);
        $this->assertSame([], $definition['series']['annotations']);
    }

    public function testMissingHeartRateDoesNotProduceAChart(): void
    {
        foreach ([new Trackdata([], $this->translator), new Trackdata([
            Trackdata::TIME => [0, 1, 2],
            Trackdata::HEARTRATE => [0, null, 0],
        ], $this->translator)] as $trackdata) {
            $chart = new HeartRateChartFactory($this->translator)->create(
                $this->context($trackdata),
                $this->unit(HeartRateUnit::BPM),
                200,
                40,
                new DistanceUnitSystem(translator: $this->translator),
                false
            );

            $this->assertNull($chart->templateData()['chart']);
        }
    }

    public function testAccountAxisPreferencesAreIsolated(): void
    {
        $trackdata = new Trackdata([
            Trackdata::TIME => [0, 1, 2],
            Trackdata::DISTANCE => [0.0, 0.125, 0.25],
            Trackdata::HEARTRATE => [100, 140, 180],
        ], $this->translator);
        $factory = new HeartRateChartFactory($this->translator);
        $time = new RunalyzeConfigurationList($this->translator, [
            'activity-view.TRAINING_PLOT_PRECISION' => '200points',
            'activity-view.TRAINING_PLOT_XAXIS_TIME' => 'true',
        ]);
        $distance = new RunalyzeConfigurationList($this->translator, [
            'activity-view.TRAINING_PLOT_PRECISION' => '200points',
            'activity-view.TRAINING_PLOT_XAXIS_TIME' => 'false',
        ]);

        foreach ([$time, $distance, $time] as $configuration) {
            $definition = $factory->heartRate(
                $this->context($trackdata, configuration: $configuration),
                $this->unit(HeartRateUnit::BPM),
                200,
                40,
                false
            );

            $this->assertNotNull($definition);
            $this->assertSame(
                $configuration === $time ? [1000, 2000] : [0.125, 0.25],
                array_column($definition['series']['data'], 0)
            );
        }
    }

    private function context(Trackdata $trackdata, ?int $average = null, ?RunalyzeConfigurationList $configuration = null): ActivityPresentationContext
    {
        $context = $this->createStub(ActivityPresentationContext::class);
        $context->method('activity')->willReturn(new Activity([
            'id' => 42,
            Activity::HR_AVG => $average,
        ], $this->translator));

        $configuration ??= new RunalyzeConfigurationList($this->translator, [
            'activity-view.TRAINING_PLOT_PRECISION' => '200points',
        ]);
        $context->method('configuration')->willReturn($configuration);
        $context->method('activityPlotSettings')->willReturn($configuration->getActivityView());
        $context->method('trackdata')->willReturn($trackdata);
        $context->method('hasRoute')->willReturn(false);

        return $context;
    }

    private function unit(string $mode): HeartRateUnit
    {
        $unit = new HeartRateUnit($this->translator);
        $unit->setFromString($mode);

        return $unit;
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
