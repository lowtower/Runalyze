<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Chart\Activity;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\PaceChartAxis;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\PaceAxisType;
use Runalyze\Metrics\Velocity\Unit\AbstractPaceUnit;
use Runalyze\Metrics\Velocity\Unit\SecondsPer100m;
use Runalyze\Metrics\Velocity\Unit\SecondsPer100y;
use Runalyze\Metrics\Velocity\Unit\SecondsPer500m;
use Runalyze\Metrics\Velocity\Unit\SecondsPer500y;
use Runalyze\Metrics\Velocity\Unit\SecondsPerKilometer;
use Runalyze\Metrics\Velocity\Unit\SecondsPerMile;

#[Group('default')]
final class PaceChartAxisTest extends TestCase
{
    /**
     * @param non-empty-list<float> $values
     * @param non-empty-list<int|float> $ticks
     */
    #[DataProvider('paceTicks')]
    public function testReciprocalTicksIncludeVisibleBounds(AbstractPaceUnit $unit, array $values, array $ticks): void
    {
        $axis = new PaceChartAxis()->create($unit, $values, PaceAxisType::AS_SPEED, false);

        $this->assertSame('reciprocal', $axis['transform']);
        $this->assertSame($ticks, $axis['ticks']);
        $this->assertSame(min($ticks), $axis['min']);
        $this->assertSame(max($ticks), $axis['max']);
    }

    /**
     * @return iterable<string, array{AbstractPaceUnit, non-empty-list<float>, non-empty-list<int|float>}>
     */
    public static function paceTicks(): iterable
    {
        yield 'kilometer' => [new SecondsPerKilometer(), [300000.0, 600000.0], [300000, 360000, 480000, 600000]];
        yield 'mile' => [new SecondsPerMile(), [483000.0, 966000.0], [450000, 600000, 900000, 3600000]];
        yield '100m' => [new SecondsPer100m(), [30000.0, 60000.0], [10000, 60000]];
        yield '100y' => [new SecondsPer100y(), [27000.0, 55000.0], [10000, 60000]];
        yield '500m' => [new SecondsPer500m(), [150000.0, 300000.0], [120000, 180000, 240000, 720000]];
        yield '500y' => [new SecondsPer500y(), [137000.0, 274000.0], [120000, 180000, 240000, 720000]];
        yield 'fractional bounds' => [new SecondsPer100m(), [9000.5, 720001.5], [9000.5, 10000, 60000, 120000, 180000, 240000, 720000, 720001.5]];
    }

    public function testLinearAndReversedLinearModesDoNotTransformValues(): void
    {
        $factory = new PaceChartAxis();
        $unit = new SecondsPerKilometer();
        $values = [300000.0, 360000.0];

        $linear = $factory->create($unit, $values, PaceAxisType::LINEAR, false);
        $reversed = $factory->create($unit, $values, PaceAxisType::REVERSE, false);

        $this->assertArrayNotHasKey('transform', $linear);
        $this->assertArrayNotHasKey('transform', $reversed);
        $this->assertArrayNotHasKey('inverse', $linear);
        $this->assertTrue($reversed['inverse']);
    }

    public function testOutlierLimitsDoNotModifyInputMeasurements(): void
    {
        $values = [100000.0, ...array_fill(0, 18, 310000.0), 3600000.0];
        $original = $values;
        $axis = new PaceChartAxis()->create(new SecondsPerKilometer(), $values, PaceAxisType::LINEAR, true);

        $this->assertEqualsWithDelta(310000.0, $axis['min'], PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(320000.0, $axis['max'], PHP_FLOAT_EPSILON);
        $this->assertSame($original, $values);
    }

    public function testManualReciprocalBoundsAreAlsoTicks(): void
    {
        $axis = new PaceChartAxis()->create(new SecondsPerKilometer(), [240000.0, 720000.0], PaceAxisType::AS_SPEED, false, 300, 540);

        $this->assertSame(300000, $axis['min']);
        $this->assertSame(540000, $axis['max']);
        $this->assertSame([300000, 360000, 480000, 540000], $axis['ticks']);
    }

    public function testManualLinearBoundsLimitOutlyingMeasurements(): void
    {
        $axis = new PaceChartAxis()->create(new SecondsPerKilometer(), [240000.0, 720000.0], PaceAxisType::REVERSE, false, 300, 540);

        $this->assertEqualsWithDelta(300000.0, $axis['min'], PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(540000.0, $axis['max'], PHP_FLOAT_EPSILON);
        $this->assertTrue($axis['inverse']);
    }

    public function testConstantPaceAndInconsistentLimitsHaveNonzeroRange(): void
    {
        $factory = new PaceChartAxis();
        $unit = new SecondsPerKilometer();
        $values = [300000.0, 300000.0];

        foreach ([
            $factory->create($unit, $values, PaceAxisType::AS_SPEED, false),
            $factory->create($unit, $values, PaceAxisType::AS_SPEED, false, 600, 300),
            $factory->create($unit, $values, PaceAxisType::LINEAR, false, 600, 300),
        ] as $axis) {
            $this->assertGreaterThan($axis['min'], $axis['max']);
        }
    }
}
