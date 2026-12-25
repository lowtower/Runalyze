<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Chart\Activity;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\ActivityChart;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\PaceChartFactory;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\PaceAxisType;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Metrics\Velocity\Unit\PaceEnum;
use Runalyze\Model\Activity\Entity as Activity;
use Runalyze\Model\Route\Entity as Route;
use Runalyze\Model\Sport\Entity as Sport;
use Runalyze\Model\Trackdata\Entity as Trackdata;
use Runalyze\Profile\Sport\SportProfile;
use Runalyze\Sports\Running\GradeAdjustedPace\Algorithm\Minetti;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class PaceChartFactoryTest extends TestCase
{
    private FakeTranslator $translator;

    protected function setUp(): void
    {
        $this->translator = new FakeTranslator();
    }

    #[DataProvider('sportUnits')]
    public function testSportSpecificPaceConversion(?int $unit, float $first, float $second, ?string $speedUnit): void
    {
        $trackdata = new Trackdata([
            Trackdata::TIME => [0, 10, 20],
        ]);
        $trackdata->setTheoreticalPace([0, 300, 600]);

        $chart = new PaceChartFactory($this->translator)->create(
            $this->context($trackdata, $unit),
            new DistanceUnitSystem($this->translator),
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
        $factory = new PaceChartFactory($this->translator);
        $spec = $this->specification($factory->create(
            $context,
            new DistanceUnitSystem($this->translator),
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
            $definition = new PaceChartFactory($this->translator)->pace($context, false, PaceAxisType::LINEAR, false);

            $this->assertNotNull($definition);
            $this->assertSame(['Pace'], array_column($definition['series'], 'name'));
        }
    }

    public function testPeaksAreOnlyRemovedIfOutliersShouldBeIgnored(): void
    {
        $trackdata = new Trackdata([
            Trackdata::TIME => range(0, 80, 10),
        ]);
        $trackdata->setTheoreticalPace([0, 300, 310, 300, 1500, 310, 300, 310, 300]);

        $context = $this->context($trackdata, PaceEnum::SECONDS_PER_KILOMETER);
        $factory = new PaceChartFactory($this->translator);

        $original = $factory->pace($context, false, PaceAxisType::LINEAR, false);
        $filtered = $factory->pace($context, false, PaceAxisType::LINEAR, true);

        $this->assertSame([40000, 1500000.0], $original['series'][0]['data'][3] ?? null);
        $this->assertSame([40000, 310000.0], $filtered['series'][0]['data'][3] ?? null);
        $this->assertSame([80000, 300000.0], $filtered['series'][0]['data'][7] ?? null);
    }

    public function testMissingPaceDoesNotProduceAChart(): void
    {
        $chart = new PaceChartFactory($this->translator)->create(
            $this->context(new Trackdata([]), PaceEnum::SECONDS_PER_KILOMETER),
            new DistanceUnitSystem($this->translator),
            false,
            PaceAxisType::AS_SPEED,
            false
        );

        $this->assertNull($chart->templateData()['chart']);
    }

    public function testDistanceTooltipUsesTheLocalizedPositionLabelAndPreferredUnit(): void
    {
        $trackdata = new Trackdata([
            Trackdata::TIME => [0, 10, 20],
            Trackdata::DISTANCE => [0, 0.1, 0.2],
        ]);
        $trackdata->setTheoreticalPace([0, 300, 600]);

        $distanceUnit = new DistanceUnitSystem($this->translator, DistanceUnitSystem::IMPERIAL);

        $spec = $this->specification(new PaceChartFactory($this->translator)->create(
            $this->context($trackdata, PaceEnum::SECONDS_PER_KILOMETER, timeAxis: false),
            $distanceUnit,
            false,
            PaceAxisType::AS_SPEED,
            false
        ));

        $this->assertSame('at', $spec['xAxis']['tooltipLabel']);
        $this->assertSame('mi', $spec['xAxis']['formatter']['unit']);
    }

    public function testCalculatedPaceSeriesFollowAccountAxisPreferences(): void
    {
        $trackdata = new Trackdata([
            Trackdata::TIME => [0, 10, 20, 30],
            Trackdata::DISTANCE => [0.0, 0.1, 0.2, 0.3],
        ]);
        $trackdata->setTheoreticalPace([0, 300, 600, 300]);

        $route = new Route([
            Route::ELEVATIONS_ORIGINAL => [100, 120, 140, 160],
        ]);
        $factory = new PaceChartFactory($this->translator);
        $distanceUnit = new DistanceUnitSystem($this->translator);

        foreach ([true, false, true] as $timeAxis) {
            $spec = $this->specification($factory->create(
                $this->context($trackdata, PaceEnum::SECONDS_PER_KILOMETER, $route, SportProfile::RUNNING, $timeAxis),
                $distanceUnit,
                false,
                PaceAxisType::AS_SPEED,
                false
            ));

            $this->assertSame(['Pace', 'Moving average', 'Grade adjusted pace (beta)'], array_column($spec['series'], 'name'));
            $expected = $timeAxis ? [10000, 20000, 30000] : [0.1, 0.2, 0.3];

            foreach ($spec['series'] as $series) {
                $this->assertSame($expected, array_column($series['data'], 0));
            }
        }

        $this->assertSame([0, 300, 600, 300], $trackdata->pace());
    }

    private function context(Trackdata $trackdata, ?int $unit, ?Route $route = null, int $profile = SportProfile::GENERIC, bool $timeAxis = true): ActivityPresentationContext
    {
        $context = $this->createStub(ActivityPresentationContext::class);
        $context->method('activity')->willReturn(new Activity([
            'id' => 42,
        ], $this->translator));

        $configuration = new RunalyzeConfigurationList($this->translator, [
            'activity-view.TRAINING_PLOT_PRECISION' => '200points',
            'activity-view.TRAINING_PLOT_XAXIS_TIME' => $timeAxis ? 'true' : 'false',
        ]);
        $context->method('configuration')->willReturn($configuration);
        $context->method('activityPlotSettings')->willReturn($configuration->getActivityView());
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
