<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Bridge\Activity\Calculation;

use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\FlatOrHillyAnalyzer;
use Runalyze\Bundle\CoreBundle\Entity\Route;
use Runalyze\Bundle\CoreBundle\Entity\Trackdata;
use Runalyze\Bundle\CoreBundle\Entity\Training;

final class FlatOrHillyAnalyzerTest extends \PHPUnit\Framework\TestCase
{
    protected FlatOrHillyAnalyzer $Analyzer;

    protected function setUp(): void
    {
        $this->Analyzer = new FlatOrHillyAnalyzer();
    }

    public function testThatElevationsAreRequired(): void
    {
        $trackdata = new Trackdata(new \Runalyze\Tests\Fake\FakeTranslator());
        $trackdata->setDistance(range(0.0, 13.5, 1.0));

        $activity = new Training(new \Runalyze\Tests\Fake\FakeTranslator());
        $activity->setDistance(13.5);
        $activity->setElevation(412);
        $activity->setTrackdata($trackdata);
        $activity->setRoute(new Route(new \Runalyze\Tests\Fake\FakeTranslator()));

        $this->assertNull($this->Analyzer->calculatePercentageHillyFor($activity));
    }

    public function testThatDistancesAreRequired(): void
    {
        $route = new Route(new \Runalyze\Tests\Fake\FakeTranslator());
        $route->setElevationsCorrected([100, 200, 350, 512, 270]);

        $activity = new Training(new \Runalyze\Tests\Fake\FakeTranslator());
        $activity->setDistance(13.5);
        $activity->setElevation(412);
        $activity->setTrackdata(new Trackdata(new \Runalyze\Tests\Fake\FakeTranslator()));
        $activity->setRoute($route);

        $this->assertNull($this->Analyzer->calculatePercentageHillyFor($activity));
    }

    public function testSimpleActivity(): void
    {
        $trackdata = new Trackdata(new \Runalyze\Tests\Fake\FakeTranslator());
        $trackdata->setDistance([0.0, 1.0, 2.2, 3.0, 4.0, 5.0, 6.0, 7.0, 8.0, 9.0, 10.0]);

        $route = new Route(new \Runalyze\Tests\Fake\FakeTranslator());
        $route->setElevationsCorrected([100, 128, 178, 188, 200, 190, 165, 150, 140, 100, 100]);

        $activity = new Training(new \Runalyze\Tests\Fake\FakeTranslator());
        $activity->setTrackdata($trackdata);
        $activity->setRoute($route);

        $this->assertEqualsWithDelta(0.30, $this->Analyzer->calculatePercentageHillyFor($activity, 0.01), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(0.58, $this->Analyzer->calculatePercentageHillyFor($activity, 0.02), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(0.78, $this->Analyzer->calculatePercentageHillyFor($activity, 0.03), PHP_FLOAT_EPSILON);
    }

    public function testArrayWithShortPeak(): void
    {
        $this->assertEqualsWithDelta(0.625, $this->Analyzer->calculatePercentageFlatForArrays(
            [0.00, 0.01, 0.05, 0.10, 0.20, 1.00, 1.60],
            [100, 104, 104, 104, 104, 104, 175],
            0.05
        ), PHP_FLOAT_EPSILON);
    }
}
