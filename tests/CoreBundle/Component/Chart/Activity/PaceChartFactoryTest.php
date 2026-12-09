<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Chart\Activity;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\ActivityChart;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\PaceChartFactory;
use Runalyze\Configuration;
use Runalyze\Metrics\Velocity\Unit\PaceEnum;
use Runalyze\Model\Activity\Entity as Activity;
use Runalyze\Model\Route\Entity as Route;
use Runalyze\Model\Sport\Entity as Sport;
use Runalyze\Model\Trackdata\Entity as Trackdata;
use Runalyze\Parameter\Application\DistanceUnitSystem;
use Runalyze\Parameter\Application\PaceAxisType;
use Runalyze\Profile\Sport\SportProfile;
use Runalyze\Sports\Running\GradeAdjustedPace\Algorithm\Minetti;
use Runalyze\View\Activity\Context;

#[Group('default')]
final class PaceChartFactoryTest extends TestCase
{
    private string $previousPrecision;

    private bool $previousTimeAxis;

    protected function setUp(): void
    {
        $configuration = Configuration::ActivityView();
        $this->previousPrecision = $configuration->plotPrecision()->valueAsString();
        $this->previousTimeAxis = $configuration->usesTimeAsXAxis();
        $configuration->plotPrecision()->setFromString('200points');
        $configuration->setValues([
            'TRAINING_PLOT_XAXIS_TIME' => 'true',
        ]);
    }

    protected function tearDown(): void
    {
        $configuration = Configuration::ActivityView();
        $configuration->plotPrecision()->setFromString($this->previousPrecision);
        $configuration->setValues([
            'TRAINING_PLOT_XAXIS_TIME' => $this->previousTimeAxis ? 'true' : 'false',
        ]);
    }

    #[DataProvider('sportUnits')]
    public function testSportSpecificPaceConversion(?int $unit, float $first, float $second, ?string $speedUnit): void
    {
        $trackdata = new Trackdata([
            Trackdata::TIME => [0, 10, 20],
        ]);
        $trackdata->setTheoreticalPace([0, 300, 600]);

        $chart = new PaceChartFactory(new \Runalyze\Tests\Fake\FakeTranslator())->create(
            $this->context($trackdata, $unit),
            new DistanceUnitSystem(),
            false,
            PaceAxisType::AS_SPEED,
            false
        );
        $spec = $this->specification($chart);

        $this->assertSame('pace_42', $chart->templateData()['css_id']);
        $this->assertSame([[10000, $first], [20000, $second]], $spec['series'][0]['data']);
        $this->assertSame(['Pace', 'Moving average'], array_column($spec['series'], 'name'));
        $this->assertSame('at', $spec['xAxis']['tooltipLabel']);
        $this->assertFalse($spec['series'][1]['visible']);
        $this->assertTrue($spec['selection']);
        $this->assertSame([0, 300, 600], $trackdata->pace());

        if ($speedUnit === null) {
            $this->assertSame('reciprocal', $spec['yAxes'][0]['transform']);
            $this->assertSame('duration', $spec['yAxes'][0]['formatter']['kind']);
        } else {
            $this->assertSame($speedUnit, $spec['yAxes'][0]['formatter']['unit']);
            $this->assertArrayNotHasKey('transform', $spec['yAxes'][0]);
        }
    }

    /**
     * @return iterable<string, array{int|null, float, float, string|null}>
     */
    public static function sportUnits(): iterable
    {
        yield 'min/km' => [PaceEnum::SECONDS_PER_KILOMETER, 300000.0, 600000.0, null];
        yield 'min/mi' => [PaceEnum::SECONDS_PER_MILE, 483000.0, 966000.0, null];
        yield 'min/100m' => [PaceEnum::SECONDS_PER_100M, 30000.0, 60000.0, null];
        yield 'min/100y' => [PaceEnum::SECONDS_PER_100Y, 27000.0, 55000.0, null];
        yield 'min/500m' => [PaceEnum::SECONDS_PER_500M, 150000.0, 300000.0, null];
        yield 'min/500y' => [PaceEnum::SECONDS_PER_500Y, 137000.0, 274000.0, null];
        yield 'km/h' => [PaceEnum::KILOMETER_PER_HOUR, 12.0, 6.0, 'km/h'];
        yield 'mph' => [PaceEnum::MILES_PER_HOUR, 7.5, 3.7, 'mph'];
        yield 'm/s' => [PaceEnum::METER_PER_SECOND, 3.3, 1.7, 'm/s'];
        yield 'missing unit' => [null, 12.0, 6.0, 'km/h'];
        yield 'unknown unit' => [999, 12.0, 6.0, 'km/h'];
    }

    public function testRunningAverageAndGapUseExistingCalculationsWithoutMutatingTrackdata(): void
    {
        $trackdata = new Trackdata([
            Trackdata::TIME => [0, 10, 20, 30],
            Trackdata::DISTANCE => [0, 0.1, 0.2, 0.3],
        ]);
        $trackdata->setTheoreticalPace([0, 300, 600, 300]);

        $route = new Route([
            Route::ELEVATIONS_ORIGINAL => [100, 120, 140, 160],
        ]);
        $context = $this->context($trackdata, PaceEnum::SECONDS_PER_KILOMETER, $route, SportProfile::RUNNING);
        $factory = new PaceChartFactory(new \Runalyze\Tests\Fake\FakeTranslator());
        $spec = $this->specification($factory->create(
            $context,
            new DistanceUnitSystem(),
            true,
            PaceAxisType::AS_SPEED,
            false
        ));

        $factor = new Minetti()->getTimeFactor((20 / 7) / 100);
        $this->assertSame(['Pace', 'Moving average', 'Grade adjusted pace (beta)'], array_column($spec['series'], 'name'));
        $this->assertSame([true, false, false], array_column($spec['series'], 'visible'));
        $this->assertSame([[10000, 300000.0], [20000, 450000.0], [30000, 400000.0]], $spec['series'][1]['data']);
        $this->assertSame([
            [10000, 1000 * round(300 * $factor)],
            [20000, 1000 * round(600 * $factor)],
            [30000, 1000 * round(300 * $factor)],
        ], $spec['series'][2]['data']);
        $this->assertSame([0, 300, 600, 300], $trackdata->pace());

        $definition = $factory->pace($context, false, PaceAxisType::REVERSE, false);
        $this->assertNotNull($definition);
        $this->assertSame(['Pace', 'Grade adjusted pace (beta)'], array_column($definition['series'], 'name'));
        $this->assertTrue($definition['axis']['inverse']);
    }

    public function testGapIsOmittedForNonRunningSportAndMissingElevation(): void
    {
        $trackdata = new Trackdata([
            Trackdata::TIME => [0, 10, 20],
            Trackdata::DISTANCE => [0, 0.1, 0.2],
        ]);
        $trackdata->setTheoreticalPace([0, 300, 300]);

        $route = new Route([
            Route::ELEVATIONS_ORIGINAL => [100, 120, 140],
        ]);

        foreach ([
            $this->context($trackdata, PaceEnum::SECONDS_PER_KILOMETER, $route, SportProfile::CYCLING),
            $this->context($trackdata, PaceEnum::SECONDS_PER_KILOMETER, null, SportProfile::RUNNING),
        ] as $context) {
            $definition = new PaceChartFactory(new \Runalyze\Tests\Fake\FakeTranslator())->pace($context, false, PaceAxisType::LINEAR, false);

            $this->assertNotNull($definition);
            $this->assertSame(['Pace'], array_column($definition['series'], 'name'));
        }
    }

    public function testMissingPaceDoesNotProduceAChart(): void
    {
        $chart = new PaceChartFactory(new \Runalyze\Tests\Fake\FakeTranslator())->create(
            $this->context(new Trackdata(), PaceEnum::SECONDS_PER_KILOMETER),
            new DistanceUnitSystem(),
            false,
            PaceAxisType::AS_SPEED,
            false
        );

        $this->assertNull($chart->templateData()['chart']);
    }

    public function testDistanceTooltipUsesTheLocalizedPositionLabelAndPreferredUnit(): void
    {
        Configuration::ActivityView()->setValues([
            'TRAINING_PLOT_XAXIS_TIME' => 'false',
        ]);
        $trackdata = new Trackdata([
            Trackdata::TIME => [0, 10, 20],
            Trackdata::DISTANCE => [0, 0.1, 0.2],
        ]);
        $trackdata->setTheoreticalPace([0, 300, 600]);

        $distanceUnit = new DistanceUnitSystem();
        $distanceUnit->set(DistanceUnitSystem::IMPERIAL);

        $spec = $this->specification(new PaceChartFactory(new \Runalyze\Tests\Fake\FakeTranslator())->create(
            $this->context($trackdata, PaceEnum::SECONDS_PER_KILOMETER),
            $distanceUnit,
            false,
            PaceAxisType::AS_SPEED,
            false
        ));

        $this->assertSame('at', $spec['xAxis']['tooltipLabel']);
        $this->assertSame('mi', $spec['xAxis']['formatter']['unit']);
    }

    private function context(Trackdata $trackdata, ?int $unit, ?Route $route = null, int $profile = SportProfile::GENERIC): Context
    {
        $context = $this->createStub(Context::class);
        $context->method('activity')->willReturn(new Activity([
            'id' => 42,
        ]));
        $context->method('trackdata')->willReturn($trackdata);
        $context->method('sport')->willReturn(new Sport([
            Sport::INTERNAL_SPORT_ID => $profile,
            ...($unit === null ? [] : [
                Sport::PACE_UNIT => (string) $unit,
            ]),
        ]));
        $context->method('hasTrackdata')->willReturn(! $trackdata->isEmpty());
        $context->method('hasRoute')->willReturn($route instanceof Route);

        if ($route instanceof Route) {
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
