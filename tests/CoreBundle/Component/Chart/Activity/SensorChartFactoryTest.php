<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Chart\Activity;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\ActivityChart;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\SensorChartFactory;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Model\Activity\Entity as Activity;
use Runalyze\Model\Trackdata\Entity as Trackdata;
use Runalyze\Parameter\Application\DistanceUnitSystem;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class SensorChartFactoryTest extends TestCase
{
    private FakeTranslator $translator;

    protected function setUp(): void
    {
        $this->translator = new FakeTranslator();
    }

    #[DataProvider('runScribeMetrics')]
    public function testRunScribeChannelsShareAnAxisAndOmitZeroAndMissingSamples(
        string $key,
        string $left,
        string $right,
        string $label,
        string $unit,
        string $leftColor,
        string $rightColor,
        float $interval
    ): void {
        $trackdata = new Trackdata([
            Trackdata::TIME => [0, 1, 2, 3, 4],
            $left => [5, 6, 0, null, 12],
            $right => [5, null, 8, 10, 0],
        ], $this->translator);
        $chart = new SensorChartFactory($this->translator)->createRunScribe($this->context($trackdata), $key, new DistanceUnitSystem(translator: $this->translator), true);
        $spec = $this->specification($chart);

        $this->assertSame($key . '_42', $chart->templateData()['css_id']);
        $this->assertSame([$label . ' (left)', $label . ' (right)'], array_column($spec['series'], 'name'));
        $this->assertSame([0, 0], array_column($spec['series'], 'axis'));
        $this->assertSame([$leftColor, $rightColor], array_column($spec['series'], 'color'));
        $this->assertSame([[1000, 6.0], [4000, 12.0]], $spec['series'][0]['data']);
        $this->assertSame([[2000, 8.0], [3000, 10.0]], $spec['series'][1]['data']);
        $this->assertCount(1, $spec['yAxes']);
        $this->assertSame($unit, $spec['yAxes'][0]['formatter']['unit']);
        $this->assertEqualsWithDelta($interval, $spec['yAxes'][0]['minInterval'], PHP_FLOAT_EPSILON);
        $this->assertTrue($spec['series'][0]['smooth']);
        $this->assertSame([], $spec['series'][0]['annotations']);
        $this->assertTrue($spec['selection']);
        $this->assertArrayNotHasKey('route', $spec);
    }

    /**
     * @return iterable<string, array{string, string, string, string, string, string, string, float}>
     */
    public static function runScribeMetrics(): iterable
    {
        yield 'impact' => ['impact_gs', Trackdata::IMPACT_GS_LEFT, Trackdata::IMPACT_GS_RIGHT, 'Impact Gs', 'G', 'rgb(98,182,0)', 'rgb(47,131,0)', 0.2];
        yield 'braking' => ['braking_gs', Trackdata::BRAKING_GS_LEFT, Trackdata::BRAKING_GS_RIGHT, 'Braking Gs', 'G', 'rgb(241,64,41)', 'rgb(190,13,0)', 0.2];
        yield 'footstrike' => ['footstrike_type', Trackdata::FOOTSTRIKE_TYPE_LEFT, Trackdata::FOOTSTRIKE_TYPE_RIGHT, 'Footstrike', '', 'rgb(124,181,236)', 'rgb(73,130,185)', 1.0];
        yield 'pronation' => ['pronation_excursion', Trackdata::PRONATION_EXCURSION_LEFT, Trackdata::PRONATION_EXCURSION_RIGHT, 'Pronation excursion', '°', 'rgb(234,46,195)', 'rgb(183,0,144)', 1.0];
    }

    public function testRightOnlyFootstrikeRetainsClassificationBands(): void
    {
        $trackdata = new Trackdata([
            Trackdata::TIME => [0, 1, 2, 3],
            Trackdata::FOOTSTRIKE_TYPE_RIGHT => [1, 5, 6, 12],
        ], $this->translator);
        $spec = $this->specification(new SensorChartFactory($this->translator)->createRunScribe(
            $this->context($trackdata),
            'footstrike_type',
            new DistanceUnitSystem(translator: $this->translator),
            false
        ));

        $this->assertSame(['Footstrike (right)'], array_column($spec['series'], 'name'));
        $this->assertSame([6, 12], $spec['yAxes'][0]['ticks']);
        $this->assertSame(0, $spec['yAxes'][0]['min']);
        $this->assertEqualsWithDelta(16.5, $spec['yAxes'][0]['max'], PHP_FLOAT_EPSILON);
        $this->assertSame([6, 12], array_column($spec['series'][0]['markings'], 'from'));
        $this->assertSame([12, 16.5], array_column($spec['series'][0]['markings'], 'to'));
    }

    public function testUnknownRunScribeMetricThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Unknown RunScribe metric: invalid');

        new SensorChartFactory($this->translator)->createRunScribe($this->context(new Trackdata([], $this->translator)), 'invalid', new DistanceUnitSystem(translator: $this->translator), false);
    }

    public function testPerformanceConditionRetainsSignedValuesZeroAndMissingSamples(): void
    {
        $trackdata = new Trackdata([
            Trackdata::TIME => [0, 1, 2, 3, 4],
            Trackdata::PERFORMANCE_CONDITION => [0, -6, 0, null, 12],
        ], $this->translator);
        $chart = new SensorChartFactory($this->translator)->createPerformanceCondition($this->context($trackdata), new DistanceUnitSystem(translator: $this->translator), false);
        $spec = $this->specification($chart);

        $this->assertSame('performancecondition_42', $chart->templateData()['css_id']);
        $this->assertSame(['Performance condition'], array_column($spec['series'], 'name'));
        $this->assertSame([[1000, -6.0], [2000, 0.0], [3000, null], [4000, 12.0]], $spec['series'][0]['data']);
        $this->assertSame([10.5, 1.5, -1.5, -10.5, -20.5, 2.0], array_column($spec['series'][0]['markings'], 'from'));
        $this->assertSame([20.5, 10.5, 1.5, -1.5, -10.5], array_column($spec['series'][0]['markings'], 'to'));
        $this->assertSame('avg: 2', $spec['series'][0]['annotations'][0]['text']);
    }

    public function testMuscleOxygenationKeepsBothSensorsAndIndependentUnits(): void
    {
        $trackdata = new Trackdata([
            Trackdata::TIME => [0, 1, 2, 3, 4],
            Trackdata::SMO2_0 => [55, 60, 0, null, 75],
            Trackdata::SMO2_1 => [55, 50, 55, 60, 65],
            Trackdata::THB_0 => [1200, 1200, 0, null, 1600],
            Trackdata::THB_1 => [1300, 1300, 1400, 1500, 1600],
        ], $this->translator);
        $chart = new SensorChartFactory($this->translator)->createMuscleOxygenation($this->context($trackdata), new DistanceUnitSystem(translator: $this->translator), true);
        $spec = $this->specification($chart);

        $this->assertSame('smo2andthb_42', $chart->templateData()['css_id']);
        $this->assertSame(['SmO2', 'SmO2 (2)', 'THb', 'THb (2)'], array_column($spec['series'], 'name'));
        $this->assertSame([0, 0, 1, 1], array_column($spec['series'], 'axis'));
        $this->assertSame(['left', 'right'], array_column($spec['yAxes'], 'position'));
        $this->assertSame('%', $spec['yAxes'][0]['formatter']['unit']);
        $this->assertSame('g/dL', $spec['yAxes'][1]['formatter']['unit']);
        $this->assertSame([[1000, 60.0], [2000, 0.0], [3000, null], [4000, 75.0]], $spec['series'][0]['data']);
        $this->assertSame([[1000, 12.0], [4000, 16.0]], $spec['series'][2]['data']);
        $this->assertSame('avg: 45 %', $spec['series'][0]['annotations'][0]['text']);
        $this->assertSame('avg: 14 g/dL', $spec['series'][2]['annotations'][0]['text']);
        $this->assertSame([], $spec['series'][1]['annotations']);
        $this->assertSame([], $spec['series'][3]['annotations']);
    }

    public function testSecondHemoglobinSensorAloneUsesFirstAxis(): void
    {
        $trackdata = new Trackdata([
            Trackdata::TIME => [0, 1, 2],
            Trackdata::THB_1 => [1000, 1250, 1500],
        ], $this->translator);
        $spec = $this->specification(new SensorChartFactory($this->translator)->createMuscleOxygenation(
            $this->context($trackdata),
            new DistanceUnitSystem(translator: $this->translator),
            false
        ));

        $this->assertCount(1, $spec['yAxes']);
        $this->assertSame('g/dL', $spec['yAxes'][0]['formatter']['unit']);
        $this->assertSame(['THb (2)'], array_column($spec['series'], 'name'));
        $this->assertSame([0], array_column($spec['series'], 'axis'));
        $this->assertSame([[1000, 12.5], [2000, 15.0]], $spec['series'][0]['data']);
    }

    public function testNoMeasurementsDoNotProduceCharts(): void
    {
        $factory = new SensorChartFactory($this->translator);
        $context = $this->context(new Trackdata([], $this->translator));
        $distanceUnit = new DistanceUnitSystem(translator: $this->translator);

        $this->assertNull($factory->createRunScribe($context, 'impact_gs', $distanceUnit, false)->templateData()['chart']);
        $this->assertNull($factory->createPerformanceCondition($context, $distanceUnit, false)->templateData()['chart']);
        $this->assertNull($factory->createMuscleOxygenation($context, $distanceUnit, false)->templateData()['chart']);
    }

    public function testBothSensorChannelsUseAccountSamplingPreferences(): void
    {
        $trackdata = new Trackdata([
            Trackdata::TIME => [0, 10, 20],
            Trackdata::DISTANCE => [0.0, 0.025, 0.05],
            Trackdata::IMPACT_GS_LEFT => [5, 6, 8],
            Trackdata::IMPACT_GS_RIGHT => [6, 8, 10],
        ], $this->translator);
        $factory = new SensorChartFactory($this->translator);
        $distanceUnit = new DistanceUnitSystem(translator: $this->translator);
        $time = new RunalyzeConfigurationList($this->translator, [
            'activity-view.TRAINING_PLOT_PRECISION' => '200points',
            'activity-view.TRAINING_PLOT_XAXIS_TIME' => 'true',
        ]);
        $distance = new RunalyzeConfigurationList($this->translator, [
            'activity-view.TRAINING_PLOT_PRECISION' => '50m',
            'activity-view.TRAINING_PLOT_XAXIS_TIME' => 'false',
        ]);

        foreach ([$time, $distance, $time] as $configuration) {
            $spec = $this->specification($factory->createRunScribe(
                $this->context($trackdata, $configuration),
                'impact_gs',
                $distanceUnit,
                false
            ));

            $this->assertCount(2, $spec['series']);
            $expected = $configuration === $time ? [10000, 20000] : [0.05];
            $this->assertSame($expected, array_column($spec['series'][0]['data'], 0));
            $this->assertSame($expected, array_column($spec['series'][1]['data'], 0));
        }
    }

    private function context(Trackdata $trackdata, ?RunalyzeConfigurationList $configuration = null): ActivityPresentationContext
    {
        $context = $this->createStub(ActivityPresentationContext::class);
        $context->method('activity')->willReturn(new Activity([
            'id' => 42,
        ], $this->translator));

        $configuration ??= new RunalyzeConfigurationList($this->translator, [
            'activity-view.TRAINING_PLOT_PRECISION' => '200points',
            'activity-view.TRAINING_PLOT_XAXIS_TIME' => 'true',
        ]);
        $context->method('configuration')->willReturn($configuration);
        $context->method('activityPlotSettings')->willReturn($configuration->getActivityView());
        $context->method('trackdata')->willReturn($trackdata);
        $context->method('hasRoute')->willReturn(false);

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
