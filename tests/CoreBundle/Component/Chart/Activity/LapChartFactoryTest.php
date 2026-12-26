<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Chart\Activity;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\LapChartFactory;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Sport\SportDetails;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class LapChartFactoryTest extends TestCase
{
    private FakeTranslator $translator;

    protected function setUp(): void
    {
        $this->translator = new FakeTranslator();
    }

    #[DataProvider('paceFormats')]
    public function testRendersBarsAndThresholds(int $unit, string $barValue, int $target, int $manualAverage, int $computedAverage, string $label): void
    {
        $context = $this->createStub(ActivityPresentationContext::class);
        $configuration = new RunalyzeConfigurationList($this->translator);
        $context->method('configuration')->willReturn($configuration);
        $context->method('viewSettings')->willReturn(new AccountActivityViewSettings($configuration));
        $context->method('activity')->willReturn(new ActivityDetails([
            ActivityDetails::DISTANCE => 2.0,
            ActivityDetails::TIME_IN_SECONDS => 616,
            ActivityDetails::SPLITS => '1.2|6:10',
            ActivityDetails::TITLE => 'Run in 5:00',
        ], $this->translator));
        $context->method('sport')->willReturn(SportDetails::fromRow([
            'speed' => $unit,
        ]));
        $context->method('trackdata')->willReturn(new TrackSeries([
            TrackSeries::TIME => [0, 308, 616],
            TrackSeries::DISTANCE => [0, 1, 2],
        ]));

        $factory = new LapChartFactory($this->translator);
        $distanceUnit = new DistanceUnitSystem($this->translator);
        $manualChart = $factory->createManual($context, $distanceUnit, false)->templateData();
        $computedChart = $factory->createComputed($context, $distanceUnit, false)->templateData();
        $this->assertNotNull($manualChart['chart']);
        $manualSpec = json_decode($manualChart['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertNotNull($computedChart['chart']);
        $computedSpec = json_decode($computedChart['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(['1.2 km'], $manualSpec['xAxis']['categories']);
        $this->assertSame(['1', '2'], $computedSpec['xAxis']['categories']);
        $this->assertSame('category', $manualSpec['xAxis']['type']);
        $this->assertSame('bar', $computedSpec['series'][0]['type']);
        $this->assertSame([[0, (float) $barValue]], $manualSpec['series'][0]['data']);
        $this->assertSame([[0, (float) $barValue], [1, (float) $barValue]], $computedSpec['series'][0]['data']);
        $this->assertEqualsWithDelta($target, $manualSpec['series'][0]['markings'][0]['from'], PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta($manualAverage, $manualSpec['series'][0]['markings'][1]['from'], PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta($computedAverage, $computedSpec['series'][0]['markings'][0]['from'], PHP_FLOAT_EPSILON);
        $this->assertSame('avg: ' . $label, $manualSpec['series'][0]['annotations'][0]['text']);
        $this->assertSame('avg: ' . $label, $computedSpec['series'][0]['annotations'][0]['text']);
        $this->assertArrayNotHasKey('selection', $computedSpec);
        $this->assertGreaterThan($manualSpec['yAxes'][0]['min'], $manualSpec['yAxes'][0]['max']);

        if ($unit === PaceUnit::SecondsPerMile->value) {
            $this->assertSame('duration', $manualSpec['yAxes'][0]['formatter']['kind']);
        } else {
            $this->assertSame('km/h', $manualSpec['yAxes'][0]['formatter']['unit']);
        }
    }

    public function testManualChartFiltersRestLapsAndKeepsUnweightedAverage(): void
    {
        $context = $this->createStub(ActivityPresentationContext::class);
        $configuration = new RunalyzeConfigurationList($this->translator);
        $context->method('configuration')->willReturn($configuration);
        $context->method('viewSettings')->willReturn(new AccountActivityViewSettings($configuration));
        $context->method('activity')->willReturn(new ActivityDetails([
            ActivityDetails::SPLITS => '1|5:00-R0.2|2:00-2|12:00',
            ActivityDetails::TITLE => 'Run in 5:00',
        ], $this->translator));
        $context->method('sport')->willReturn(new SportDetails(paceUnit: PaceUnit::SecondsPerKilometer));

        $chart = new LapChartFactory($this->translator)->createManual($context, new DistanceUnitSystem($this->translator), true)->templateData();
        $this->assertNotNull($chart['chart']);
        $spec = json_decode($chart['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(['1 km', '2 km'], $spec['xAxis']['categories']);
        $this->assertSame([[0, 300000.0], [1, 360000.0]], $spec['series'][0]['data']);
        $this->assertSame(0, $spec['yAxes'][0]['min']);
        $this->assertEqualsWithDelta(330000, $spec['series'][0]['markings'][1]['from'], PHP_FLOAT_EPSILON);
    }

    public function testComputedChartRetainsPartialFinalLap(): void
    {
        $context = $this->createStub(ActivityPresentationContext::class);
        $configuration = new RunalyzeConfigurationList($this->translator);
        $context->method('configuration')->willReturn($configuration);
        $context->method('viewSettings')->willReturn(new AccountActivityViewSettings($configuration));
        $context->method('activity')->willReturn(new ActivityDetails([
            ActivityDetails::DISTANCE => 2.5,
            ActivityDetails::TIME_IN_SECONDS => 750,
        ], $this->translator));
        $context->method('sport')->willReturn(new SportDetails(paceUnit: PaceUnit::SecondsPerKilometer));
        $context->method('trackdata')->willReturn(new TrackSeries([
            TrackSeries::TIME => [0, 300, 600, 750],
            TrackSeries::DISTANCE => [0, 1, 2, 2.5],
        ]));

        $chart = new LapChartFactory($this->translator)->createComputed($context, new DistanceUnitSystem($this->translator), false)->templateData();
        $this->assertNotNull($chart['chart']);
        $spec = json_decode($chart['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(['1', '2', '3'], $spec['xAxis']['categories']);
        $this->assertSame([[0, 300000.0], [1, 300000.0], [2, 300000.0]], $spec['series'][0]['data']);
        $this->assertGreaterThan($spec['yAxes'][0]['min'], $spec['yAxes'][0]['max']);
    }

    public function testMissingLapDataProducesSpecificErrors(): void
    {
        $context = $this->createStub(ActivityPresentationContext::class);
        $configuration = new RunalyzeConfigurationList($this->translator);
        $context->method('configuration')->willReturn($configuration);
        $context->method('viewSettings')->willReturn(new AccountActivityViewSettings($configuration));
        $context->method('activity')->willReturn(new ActivityDetails([], $this->translator));
        $context->method('trackdata')->willReturn(new TrackSeries([]));
        $factory = new LapChartFactory($this->translator);
        $unit = new DistanceUnitSystem($this->translator);

        $manual = $factory->createManual($context, $unit, false)->templateData();
        $computed = $factory->createComputed($context, $unit, false)->templateData();

        $this->assertNull($manual['chart']);
        $this->assertNull($computed['chart']);
        $this->assertSame('There are no manual laps.', $manual['error'] ?? null);
        $this->assertSame("No GPS-data available. Can't compute laps.", $computed['error'] ?? null);
    }

    /**
     * @return iterable<string, array{int, string, int, int, int, string}>
     */
    public static function paceFormats(): iterable
    {
        yield 'minutes per mile' => [PaceUnit::SecondsPerMile->value, '496000', 482803, 496214, 495678, '8:16'];
        yield 'kilometers per hour' => [PaceUnit::KilometerPerHour->value, '11.7', 12, 12, 12, '11,7'];
        yield 'unknown unit' => [999, '11.7', 12, 12, 12, '11,7'];
    }
}
