<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Bridge\Activity\Calculation;

use PHPUnit\Framework\Attributes\Group;
use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\TrimpCalculator;
use Runalyze\Bundle\CoreBundle\Component\Account\Gender;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Entity\Trackdata;
use Runalyze\Bundle\CoreBundle\Entity\Training;

#[Group('default')]
final class TrimpCalculatorTest extends \PHPUnit\Framework\TestCase
{
    protected TrimpCalculator $Calculator;

    protected Training $Activity;

    protected function setUp(): void
    {
        $this->Activity = new Training();
        $this->Activity->setSport(new Sport());

        $this->Calculator = new TrimpCalculator(10000, 400);
    }

    public function testEmptyActivity(): void
    {
        $this->Calculator->calculateFor($this->Activity, Gender::Male, 200, 60);

        $this->assertSame(0, $this->Activity->getTrimp());
    }

    public function testInvalidActivity(): void
    {
        $this->Activity->setS(1);
        $this->Activity->setPulseAvg(400);

        $this->Calculator->calculateFor($this->Activity, Gender::Male, 200, 60);

        $this->assertNull($this->Activity->getTrimp());
    }

    public function testRecordedHeartRateTakesPrecedenceOverTheAverage(): void
    {
        $this->Activity->setS(1800);
        $this->Activity->setPulseAvg(100);
        $this->Activity->setTrackdata(new Trackdata()->setTime([900, 1800])->setHeartrate([130, 130]));

        $this->Calculator->calculateFor($this->Activity, Gender::Male, 200, 40);

        $this->assertSame(31, $this->Activity->getTrimp());
    }

    public function testEqualMaximalAndRestingHeartRate(): void
    {
        $this->Activity->setS(1800);
        $this->Activity->setPulseAvg(130);

        $this->Calculator->calculateFor($this->Activity, Gender::Male, 70, 70);

        $this->assertSame(25, $this->Activity->getTrimp());
    }
}
