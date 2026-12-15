<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Athlete;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityCalculator;
use Runalyze\Calculation\Trimp\Calculator as TrimpCalculator;
use Runalyze\Model\Activity\Entity as ActivityEntity;
use Runalyze\Model\Route\Entity as RouteEntity;
use Runalyze\Model\Trackdata\Entity as TrackdataEntity;
use Runalyze\Sports\Running\VO2max\EffectiveVO2max;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class ActivityCalculatorTest extends TestCase
{
    public function testVO2maxUsesExplicitHeartRateAndElevationCorrections(): void
    {
        $activity = new ActivityEntity([
            ActivityEntity::DISTANCE => 10,
            ActivityEntity::TIME_IN_SECONDS => 3000,
            ActivityEntity::HR_AVG => 150,
        ], new FakeTranslator());
        $route = new RouteEntity([
            RouteEntity::ELEVATION_UP => 500,
            RouteEntity::ELEVATION_DOWN => 100,
        ]);
        $calculator = new ActivityCalculator($activity, route: $route);

        $expected = new EffectiveVO2max();
        $expected->fromPace(10.0, 3000);
        $this->assertSame($expected->uncorrectedValue(), $calculator->estimateVO2maxByTime());

        $expected->fromPaceAndHR(10.0, 3000, 150 / 180);
        $this->assertSame($expected->value(), $calculator->estimateVO2maxByHeartRate(180));

        $this->assertEqualsWithDelta(11.8, $calculator->correctedDistance(500, 100, 4, -2), 0.000001);
        $expected->fromPaceAndHR(11.8, 3000, 150 / 180);
        $this->assertSame($expected->value(), $calculator->estimateVO2maxByHeartRateWithElevation(180, 4, -2));
    }

    public function testElevationFallbackDistinguishesMissingRouteFromZeroElevationRoute(): void
    {
        $activity = new ActivityEntity([
            ActivityEntity::ELEVATION => 100,
        ], new FakeTranslator());
        $route = new RouteEntity([
            RouteEntity::ELEVATION => 500,
        ]);

        $this->assertSame([100, 100], new ActivityCalculator($activity)->elevations());
        $this->assertSame([500, 500], new ActivityCalculator($activity, route: $route)->elevations());
        $this->assertSame([0, 0], new ActivityCalculator($activity, route: new RouteEntity())->elevations());
    }

    public function testTrackHeartRateTakesPrecedenceOverMeasuredAverageAndFallback(): void
    {
        $translator = new FakeTranslator();
        $activity = new ActivityEntity([
            ActivityEntity::TIME_IN_SECONDS => 3600,
            ActivityEntity::HR_AVG => 150,
        ], $translator);
        $trackdata = new TrackdataEntity([
            TrackdataEntity::TIME => [1800, 3600],
            TrackdataEntity::HEARTRATE => [125, 175],
        ], $translator);
        $calculator = new ActivityCalculator($activity, $trackdata);
        $athlete = new Athlete(null, 180, 50);
        $expected = new TrimpCalculator($athlete, [
            125 => 1800,
            175 => 1800,
        ]);

        $this->assertFalse($calculator->needsFallbackHeartRate());
        $this->assertEqualsWithDelta(round($expected->value()), $calculator->calculateTrimp($athlete, 130), PHP_FLOAT_EPSILON);
        $this->assertGreaterThan(new ActivityCalculator($activity)->calculateTrimp($athlete, 130), $calculator->calculateTrimp($athlete, 130));
    }

    public function testMeasuredAverageTakesPrecedenceWhenTrackHeartRateIsEmpty(): void
    {
        $translator = new FakeTranslator();
        $activity = new ActivityEntity([
            ActivityEntity::TIME_IN_SECONDS => 3600,
            ActivityEntity::HR_AVG => 150,
        ], $translator);
        $trackdata = new TrackdataEntity([
            TrackdataEntity::TIME => [1800, 3600],
            TrackdataEntity::HEARTRATE => [0, 0],
        ], $translator);
        $calculator = new ActivityCalculator($activity, $trackdata);
        $athlete = new Athlete(null, 180, 50);
        $expected = new TrimpCalculator($athlete, [
            150 => 3600,
        ]);

        $this->assertFalse($calculator->needsFallbackHeartRate());
        $this->assertEqualsWithDelta(round($expected->value()), $calculator->calculateTrimp($athlete, 130), PHP_FLOAT_EPSILON);
        $this->assertSame(new ActivityCalculator($activity)->calculateTrimp($athlete, 130), $calculator->calculateTrimp($athlete, 130));
    }

    public function testInconsistentTrackHeartRateAndTimeAreRejected(): void
    {
        $translator = new FakeTranslator();
        $trackdata = new TrackdataEntity([
            TrackdataEntity::TIME => [10, 20, 30, 40],
            TrackdataEntity::HEARTRATE => [125, 175],
        ], $translator);
        $calculator = new ActivityCalculator(new ActivityEntity([], $translator), $trackdata);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Heart rate and duration array must be of equal size.');

        $calculator->calculateTrimp(new Athlete(null, 180, 50), 130);
    }

    public function testExplicitCalculatorUsesProvidedFallbackHeartRate(): void
    {
        $translator = new FakeTranslator();
        $activity = new ActivityEntity([
            ActivityEntity::TIME_IN_SECONDS => 3600,
        ], $translator);

        $calculator = new ActivityCalculator($activity);
        $athlete = new Athlete(null, 180, 50);

        $this->assertTrue($calculator->needsFallbackHeartRate());
        $this->assertGreaterThan(0, $calculator->calculateTrimp($athlete, 140));
        $this->assertEqualsWithDelta(0.0, $calculator->calculateTrimp($athlete, 0), PHP_FLOAT_EPSILON);
    }

    public function testEmptyActivityReturnsZeroEstimatesAndTrainingLoad(): void
    {
        $calculator = new ActivityCalculator(new ActivityEntity([], new FakeTranslator()));
        $athlete = new Athlete(null, 200, 60);

        $this->assertEqualsWithDelta(0.0, (float) $calculator->estimateVO2maxByTime(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(0.0, (float) $calculator->estimateVO2maxByHeartRate(200), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(0.0, (float) $calculator->estimateVO2maxByHeartRateWithElevation(200, 2, -1), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(0.0, $calculator->calculateTrimp($athlete, 0), PHP_FLOAT_EPSILON);
    }

    public function testElevationCorrectionsPreserveAscentAndDescentSemantics(): void
    {
        $activity = new ActivityEntity([
            ActivityEntity::DISTANCE => 10,
            ActivityEntity::TIME_IN_SECONDS => 3000,
            ActivityEntity::HR_AVG => 150,
            ActivityEntity::ELEVATION => 100,
        ], new FakeTranslator());
        $onlyActivity = new ActivityCalculator($activity);
        $onlyElevation = new ActivityCalculator($activity, route: new RouteEntity([
            RouteEntity::ELEVATION => 500,
        ]));
        $ascentAndDescent = new ActivityCalculator($activity, route: new RouteEntity([
            RouteEntity::ELEVATION_UP => 500,
            RouteEntity::ELEVATION_DOWN => 100,
        ]));
        $onlyDescent = new ActivityCalculator($activity, route: new RouteEntity([
            RouteEntity::ELEVATION => 500,
            RouteEntity::ELEVATION_UP => 0,
            RouteEntity::ELEVATION_DOWN => 500,
        ]));

        $this->assertSame([0, 500], $onlyDescent->elevations());

        $flat = (float) $onlyActivity->estimateVO2maxByHeartRate(200);
        $activityElevation = (float) $onlyActivity->estimateVO2maxByHeartRateWithElevation(200, 2, -1);
        $routeElevation = (float) $onlyElevation->estimateVO2maxByHeartRateWithElevation(200, 2, -1);
        $upAndDown = (float) $ascentAndDescent->estimateVO2maxByHeartRateWithElevation(200, 2, -1);
        $down = (float) $onlyDescent->estimateVO2maxByHeartRateWithElevation(200, 2, -1);

        $this->assertGreaterThan($flat, $activityElevation);
        $this->assertGreaterThan($activityElevation, $routeElevation);
        $this->assertGreaterThan($routeElevation, $upAndDown);
        $this->assertGreaterThan($down, $routeElevation);

        $this->assertSame($onlyActivity->estimateVO2maxByHeartRate(200, 10.1), $onlyActivity->estimateVO2maxByHeartRateWithElevation(200, 2, -1));
        $this->assertSame($onlyElevation->estimateVO2maxByHeartRate(200, 10.5), $onlyElevation->estimateVO2maxByHeartRateWithElevation(200, 2, -1));
        $this->assertSame($ascentAndDescent->estimateVO2maxByHeartRate(200, 10.9), $ascentAndDescent->estimateVO2maxByHeartRateWithElevation(200, 2, -1));
        $this->assertSame($onlyDescent->estimateVO2maxByHeartRate(200, 9.5), $onlyDescent->estimateVO2maxByHeartRateWithElevation(200, 2, -1));
    }

    public function testVO2maxAndTrainingLoadForRunningActivity(): void
    {
        $activity = new ActivityEntity([
            ActivityEntity::DISTANCE => 10,
            ActivityEntity::TIME_IN_SECONDS => 3000,
            ActivityEntity::HR_AVG => 150,
        ], new FakeTranslator());
        $calculator = new ActivityCalculator($activity);
        $athlete = new Athlete(null, 200, 60);

        $byTime = (float) $calculator->estimateVO2maxByTime();
        $byHeartRate = (float) $calculator->estimateVO2maxByHeartRate(200);

        $this->assertGreaterThan(0.0, $byTime);
        $this->assertGreaterThan($byTime, $byHeartRate);
        $this->assertGreaterThan(0.0, (float) $calculator->estimateVO2maxByHeartRateWithElevation(200, 2, -1));
        $this->assertGreaterThan(0.0, $calculator->calculateTrimp($athlete, 0));
    }
}
