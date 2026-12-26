<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Account\Athlete;
use Runalyze\Bundle\CoreBundle\Component\Account\Gender;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityCalculator;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\RouteSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Tool\TrimpFormula;
use Runalyze\Bundle\CoreBundle\Component\Running\DanielsGilbertFormula;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class ActivityCalculatorTest extends TestCase
{
    public function testVO2maxUsesExplicitHeartRateAndElevationCorrections(): void
    {
        $activity = new ActivityDetails([
            ActivityDetails::DISTANCE => 10,
            ActivityDetails::TIME_IN_SECONDS => 3000,
            ActivityDetails::HR_AVG => 150,
        ], new FakeTranslator());
        $route = new RouteSeries([
            RouteSeries::ELEVATION_UP => 500,
            RouteSeries::ELEVATION_DOWN => 100,
        ]);
        $calculator = new ActivityCalculator($activity, route: $route);

        $formula = new DanielsGilbertFormula();

        $this->assertSame(round($formula->estimateFromRaceResult(10.0, 3000), 2), $calculator->estimateVO2maxByTime());

        $this->assertSame(round($formula->estimateFromHeartRate(10.0, 3000, 150 / 180), 2), $calculator->estimateVO2maxByHeartRate(180));

        $this->assertEqualsWithDelta(11.8, $calculator->correctedDistance(500, 100, 4, -2), 0.000001);
        $this->assertSame(round($formula->estimateFromHeartRate(11.8, 3000, 150 / 180), 2), $calculator->estimateVO2maxByHeartRateWithElevation(180, 4, -2));
    }

    public function testElevationFallbackDistinguishesMissingRouteFromZeroElevationRoute(): void
    {
        $activity = new ActivityDetails([
            ActivityDetails::ELEVATION => 100,
        ], new FakeTranslator());
        $route = new RouteSeries([
            RouteSeries::ELEVATION => 500,
        ]);

        $this->assertSame([100, 100], new ActivityCalculator($activity)->elevations());
        $this->assertSame([500, 500], new ActivityCalculator($activity, route: $route)->elevations());
        $this->assertSame([0, 0], new ActivityCalculator($activity, route: new RouteSeries())->elevations());
    }

    public function testTrackHeartRateTakesPrecedenceOverMeasuredAverageAndFallback(): void
    {
        $translator = new FakeTranslator();
        $activity = new ActivityDetails([
            ActivityDetails::TIME_IN_SECONDS => 3600,
            ActivityDetails::HR_AVG => 150,
        ], $translator);
        $trackdata = new TrackSeries([
            TrackSeries::TIME => [1800, 3600],
            TrackSeries::HEARTRATE => [125, 175],
        ]);
        $calculator = new ActivityCalculator($activity, $trackdata);
        $athlete = new Athlete(Gender::None, 180, 50);
        $expected = new TrimpFormula($athlete)->valueFor([
            125 => 1800,
            175 => 1800,
        ]);

        $this->assertFalse($calculator->needsFallbackHeartRate());
        $this->assertEqualsWithDelta(round($expected), $calculator->calculateTrimp($athlete, 130), PHP_FLOAT_EPSILON);
        $this->assertGreaterThan(new ActivityCalculator($activity)->calculateTrimp($athlete, 130), $calculator->calculateTrimp($athlete, 130));
    }

    public function testMeasuredAverageTakesPrecedenceWhenTrackHeartRateIsEmpty(): void
    {
        $translator = new FakeTranslator();
        $activity = new ActivityDetails([
            ActivityDetails::TIME_IN_SECONDS => 3600,
            ActivityDetails::HR_AVG => 150,
        ], $translator);
        $trackdata = new TrackSeries([
            TrackSeries::TIME => [1800, 3600],
            TrackSeries::HEARTRATE => [0, 0],
        ]);
        $calculator = new ActivityCalculator($activity, $trackdata);
        $athlete = new Athlete(Gender::None, 180, 50);
        $expected = new TrimpFormula($athlete)->valueFor([
            150 => 3600,
        ]);

        $this->assertFalse($calculator->needsFallbackHeartRate());
        $this->assertEqualsWithDelta(round($expected), $calculator->calculateTrimp($athlete, 130), PHP_FLOAT_EPSILON);
        $this->assertSame(new ActivityCalculator($activity)->calculateTrimp($athlete, 130), $calculator->calculateTrimp($athlete, 130));
    }

    public function testInconsistentTrackHeartRateAndTimeAreRejected(): void
    {
        $translator = new FakeTranslator();
        $trackdata = new TrackSeries([
            TrackSeries::TIME => [10, 20, 30, 40],
            TrackSeries::HEARTRATE => [125, 175],
        ]);
        $calculator = new ActivityCalculator(new ActivityDetails([], $translator), $trackdata);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Heart rate and duration array must be of equal size.');

        $calculator->calculateTrimp(new Athlete(Gender::None, 180, 50), 130);
    }

    public function testExplicitCalculatorUsesProvidedFallbackHeartRate(): void
    {
        $translator = new FakeTranslator();
        $activity = new ActivityDetails([
            ActivityDetails::TIME_IN_SECONDS => 3600,
        ], $translator);

        $calculator = new ActivityCalculator($activity);
        $athlete = new Athlete(Gender::None, 180, 50);

        $this->assertTrue($calculator->needsFallbackHeartRate());
        $this->assertGreaterThan(0, $calculator->calculateTrimp($athlete, 140));
        $this->assertEqualsWithDelta(0.0, $calculator->calculateTrimp($athlete, 0), PHP_FLOAT_EPSILON);
    }

    public function testEmptyActivityReturnsZeroEstimatesAndTrainingLoad(): void
    {
        $calculator = new ActivityCalculator(new ActivityDetails([], new FakeTranslator()));
        $athlete = new Athlete(Gender::None, 200, 60);

        $this->assertEqualsWithDelta(0.0, $calculator->estimateVO2maxByTime(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(0.0, $calculator->estimateVO2maxByHeartRate(200), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(0.0, $calculator->estimateVO2maxByHeartRateWithElevation(200, 2, -1), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(0.0, $calculator->calculateTrimp($athlete, 0), PHP_FLOAT_EPSILON);
    }

    public function testElevationCorrectionsPreserveAscentAndDescentSemantics(): void
    {
        $activity = new ActivityDetails([
            ActivityDetails::DISTANCE => 10,
            ActivityDetails::TIME_IN_SECONDS => 3000,
            ActivityDetails::HR_AVG => 150,
            ActivityDetails::ELEVATION => 100,
        ], new FakeTranslator());
        $onlyActivity = new ActivityCalculator($activity);
        $onlyElevation = new ActivityCalculator($activity, route: new RouteSeries([
            RouteSeries::ELEVATION => 500,
        ]));
        $ascentAndDescent = new ActivityCalculator($activity, route: new RouteSeries([
            RouteSeries::ELEVATION_UP => 500,
            RouteSeries::ELEVATION_DOWN => 100,
        ]));
        $onlyDescent = new ActivityCalculator($activity, route: new RouteSeries([
            RouteSeries::ELEVATION => 500,
            RouteSeries::ELEVATION_UP => 0,
            RouteSeries::ELEVATION_DOWN => 500,
        ]));

        $this->assertSame([0, 500], $onlyDescent->elevations());

        $flat = $onlyActivity->estimateVO2maxByHeartRate(200);
        $activityElevation = $onlyActivity->estimateVO2maxByHeartRateWithElevation(200, 2, -1);
        $routeElevation = $onlyElevation->estimateVO2maxByHeartRateWithElevation(200, 2, -1);
        $upAndDown = $ascentAndDescent->estimateVO2maxByHeartRateWithElevation(200, 2, -1);
        $down = $onlyDescent->estimateVO2maxByHeartRateWithElevation(200, 2, -1);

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
        $activity = new ActivityDetails([
            ActivityDetails::DISTANCE => 10,
            ActivityDetails::TIME_IN_SECONDS => 3000,
            ActivityDetails::HR_AVG => 150,
        ], new FakeTranslator());
        $calculator = new ActivityCalculator($activity);
        $athlete = new Athlete(Gender::None, 200, 60);

        $byTime = $calculator->estimateVO2maxByTime();
        $byHeartRate = $calculator->estimateVO2maxByHeartRate(200);

        $this->assertGreaterThan(0.0, $byTime);
        $this->assertGreaterThan($byTime, $byHeartRate);
        $this->assertGreaterThan(0.0, $calculator->estimateVO2maxByHeartRateWithElevation(200, 2, -1));
        $this->assertGreaterThan(0.0, $calculator->calculateTrimp($athlete, 0));
    }
}
