<?php

declare(strict_types=1);

namespace Runalyze\Model\Activity\Splits;

use PHPUnit\Framework\Attributes\Group;
use Runalyze\Bundle\CoreBundle\Component\Activity\Laps\LapIntensity;

#[Group('default')]
final class ObjectTest extends \PHPUnit\Framework\TestCase
{
    public function testInvalidConstructor(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Entity([new \stdClass(), new \stdClass()]);
    }

    public function testStringConstructor(): void
    {
        $Split1 = new Split(1.00, 260, false);
        $Split2 = new Split(1.00, 200, true);
        $Splits = new Entity($Split1->asString() . Entity::SEPARATOR . $Split2->asString());

        $this->assertFalse($Splits->isEmpty());
        $this->assertSame(2, $Splits->num());
        $this->assertEquals($Split1, $Splits->at(0));
        $this->assertEquals($Split2, $Splits->at(1));
        $this->assertSame(
            $Split1->asString() . Entity::SEPARATOR . $Split2->asString(),
            $Splits->asString()
        );
    }

    public function testStoredSplitsPreserveDistancesDurationsAndIntensities(): void
    {
        $stored = '1.200|5:20-R0.400|1:20-W1.000|3:17';
        $splits = new Entity($stored);

        $this->assertSame($stored, $splits->asString());
        $this->assertSame(3, $splits->num());
        $this->assertEqualsWithDelta(2.6, $splits->totalDistance(), 0.000001);
        $this->assertSame(597, $splits->totalTime());
        $this->assertTrue($splits->at(0)->isActive());
        $this->assertFalse($splits->at(1)->isActive());
        $this->assertSame(LapIntensity::Warmup, $splits->at(2)->getIntensity());
    }

    public function testClonedSplitsCanBeModifiedIndependently(): void
    {
        $original = new Entity('1.000|5:00-R0.500|2:00');
        $copy = clone $original;
        $copy->at(0)->setDistance(2.0);
        $copy->at(1)->setResting(false);

        $this->assertSame('1.000|5:00-R0.500|2:00', $original->asString());
        $this->assertSame('2.000|5:00-0.500|2:00', $copy->asString());
    }

    public function testArrayConstructorDiscardsEmptySplitsButKeepsSingleLap(): void
    {
        $splits = new Entity([new Split(), new Split(1.0, 300)]);

        $this->assertSame(1, $splits->num());
        $this->assertSame('1.000|5:00', $splits->asString());
    }

    public function testArrays(): void
    {
        $Split1 = new Split(1.00, 260, false);
        $Split2 = new Split(1.00, 200, true);
        $Splits1 = new Entity([$Split1, $Split2]);

        $Splits2 = new Entity();
        $Splits2->add($Split1);
        $Splits2->add($Split2);

        $this->assertCount(2, $Splits1->asArray());
        $this->assertEquals($Splits1->asArray(), $Splits2->asArray());
    }

    public function testSummation(): void
    {
        $Splits = new Entity([
            new Split(1, 300),
            new Split(1.5, 450),
            new Split(1.5, 450),
            new Split(2, 600),
        ]);

        $this->assertEquals(6, $Splits->totalDistance());
        $this->assertSame(1800, $Splits->totalTime());
    }

    public function testActiveAndInactiveFlags(): void
    {
        $Split1 = new Split(1.00, 300, false);
        $Split2 = new Split(1.00, 300, false);
        $Splits = new Entity([$Split1, $Split2]);

        $this->assertFalse($Splits->hasActiveAndInactiveLaps());
        $this->assertFalse($Splits->hasActiveLaps());

        $Split1->setResting(false);

        $this->assertTrue($Splits->hasActiveAndInactiveLaps());
        $this->assertTrue($Splits->hasActiveLaps());
        $this->assertFalse($Splits->hasActiveLaps(2));

        $Split2->setResting(false);

        $this->assertTrue($Splits->hasActiveLaps(2));
    }
}
