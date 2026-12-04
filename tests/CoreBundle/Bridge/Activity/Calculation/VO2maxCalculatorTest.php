<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Bridge\Activity\Calculation;

use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\VO2maxCalculator;
use Runalyze\Bundle\CoreBundle\Entity\Route;
use Runalyze\Bundle\CoreBundle\Entity\Training;

final class VO2maxCalculatorTest extends \PHPUnit\Framework\TestCase
{
    protected VO2maxCalculator $Calculator;

    protected Training $Activity;

    protected function setUp(): void
    {
        $this->Calculator = new VO2maxCalculator();
        $this->Activity = new Training(new \Runalyze\Tests\Fake\FakeTranslator());
        $this->Activity->setRoute(new Route(new \Runalyze\Tests\Fake\FakeTranslator()));
    }

    protected function setDataToActivity(float $duration, ?float $distance, ?int $heartRate): void
    {
        $this->Activity->setS($duration);
        $this->Activity->setDistance($distance);
        $this->Activity->setPulseAvg($heartRate);
    }

    public function testCalculationForEmptyActivity(): void
    {
        $this->Calculator->calculateFor($this->Activity, 200, 0, 0);

        $this->assertEqualsWithDelta(0.0, $this->Activity->getVO2maxByTime(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(0.0, $this->Activity->getVO2max(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(0.0, $this->Activity->getVO2maxWithElevation(), PHP_FLOAT_EPSILON);
    }

    public function testCalculationForSimpleActivityAtExpectedHeartRate(): void
    {
        $this->setDataToActivity(2481, 10.0, 190);
        $this->Calculator->calculateFor($this->Activity, 200, 0, 0);

        $this->assertEqualsWithDelta(50.0, $this->Activity->getVO2maxByTime(), 0.1);
        $this->assertEqualsWithDelta(50.0, $this->Activity->getVO2max(), 0.5);
        $this->assertEqualsWithDelta($this->Activity->getVO2max(), $this->Activity->getVO2maxWithElevation(), 0.01);
    }

    public function testCalculationForSimpleActivityAtLowerHeartRate(): void
    {
        $this->setDataToActivity(2481, 10.0, 170);
        $this->Calculator->calculateFor($this->Activity, 200, 0, 0);

        $this->assertEqualsWithDelta(50.0, $this->Activity->getVO2maxByTime(), 0.1);
        $this->assertGreaterThan(55.0, $this->Activity->getVO2max());
    }

    public function testCalculationForSimpleElevationCorrection(): void
    {
        $this->setDataToActivity(2481, 10.0, 170);
        $this->Activity->setElevation(120);

        $this->Calculator->calculateFor($this->Activity, 200, 0, 0);
        $vo2maxWithoutCorrection = $this->Activity->getVO2maxWithElevation();

        $this->Calculator->calculateFor($this->Activity, 200, 3, -1);
        $vo2maxWithCorrection = $this->Activity->getVO2maxWithElevation();

        $this->assertGreaterThan($vo2maxWithoutCorrection, $vo2maxWithCorrection);

        $this->Activity->getRoute()
            ->setElevation(150);

        $this->Calculator->calculateFor($this->Activity, 200, 3, -1);
        $vo2maxWithCorrectionViaRoute = $this->Activity->getVO2maxWithElevation();

        $this->assertGreaterThan($vo2maxWithCorrection, $vo2maxWithCorrectionViaRoute);

        $this->Activity->getRoute()
            ->setElevationUp(150);
        $this->Activity->getRoute()
            ->setElevationDown(0);

        $this->Calculator->calculateFor($this->Activity, 200, 3, -1);
        $vo2maxWithDetailedCorrectionViaRoute = $this->Activity->getVO2maxWithElevation();

        $this->assertGreaterThan($vo2maxWithCorrectionViaRoute, $vo2maxWithDetailedCorrectionViaRoute);
    }
}
