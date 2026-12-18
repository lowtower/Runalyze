<?php

declare(strict_types=1);

namespace Runalyze\Model\Trackdata;

use PHPUnit\Framework\Attributes\Group;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class LoopTest extends \PHPUnit\Framework\TestCase
{
    public function testSimpleLoop(): void
    {
        $Loop = new Loop(new Entity([
            Entity::TIME => [0, 1, 2, 3, 4, 5],
        ]), new FakeTranslator());

        $i = 0;
        while ($Loop->nextStep()) {
            $i++;
            $this->assertSame($i, $Loop->time());
        }

        $this->assertTrue($Loop->isAtEnd());
    }

    public function testReset(): void
    {
        $Loop = new Loop(new Entity([
            Entity::TIME => [0, 1, 2, 3, 4, 5],
        ]), new FakeTranslator());

        $Loop->setStepSize(2);

        $Loop->nextStep();
        $this->assertEquals(2, $Loop->current(Entity::TIME));

        $Loop->reset();
        $Loop->nextStep();
        $this->assertEquals(2, $Loop->current(Entity::TIME));
    }

    public function testStepSize(): void
    {
        $Loop = new Loop(new Entity([
            Entity::TIME => [0, 1, 2, 3, 4, 5],
        ]), new FakeTranslator());

        $Loop->setStepSize(2);

        $Loop->nextStep();
        $this->assertEquals(2, $Loop->current(Entity::TIME));

        $Loop->nextStep();
        $this->assertEquals(4, $Loop->current(Entity::TIME));

        $Loop->nextStep();
        $this->assertEquals(5, $Loop->current(Entity::TIME));

        $Loop->nextStep();
        $this->assertEquals(5, $Loop->current(Entity::TIME));
    }

    public function testStatistics(): void
    {
        $Loop = new Loop(new Entity([
            Entity::TIME => [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10],
            Entity::HEARTRATE => [0, 80, 85, 90, 95, 100, 90, 90, 90, 90, 90],
        ]), new FakeTranslator());
        $Loop->setStepSize(5);
        $Loop->nextStep();
        $this->assertEquals(5, $Loop->current(Entity::TIME));
        $this->assertEquals(5, $Loop->difference(Entity::TIME));
        $this->assertEquals(15, $Loop->sum(Entity::TIME));
        $this->assertEquals(90, $Loop->average(Entity::HEARTRATE));
        $this->assertEquals(0, $Loop->distance());
        $this->assertEquals(0, $Loop->difference(Entity::DISTANCE));
        $this->assertEquals(0, $Loop->sum(Entity::DISTANCE));
        $this->assertEquals(0, $Loop->average(Entity::DISTANCE));

        $Loop->nextStep();
    }

    public function testDistanceMove(): void
    {
        $Loop = new Loop(new Entity([
            Entity::DISTANCE => [0, 0.5, 1.0, 2.0, 3.0, 3.2, 3.5, 3.7, 4.0],
        ]), new FakeTranslator());

        $Loop->nextKilometer();
        $this->assertEqualsWithDelta(1.0, $Loop->distance(), PHP_FLOAT_EPSILON);
        $Loop->nextKilometer();
        $this->assertEqualsWithDelta(2.0, $Loop->distance(), PHP_FLOAT_EPSILON);
        $Loop->moveDistance(0.4);
        $this->assertEqualsWithDelta(3.0, $Loop->distance(), PHP_FLOAT_EPSILON);
        $Loop->moveDistance(0.4);
        $this->assertEqualsWithDelta(3.5, $Loop->distance(), PHP_FLOAT_EPSILON);

        $Loop->reset();
        $Loop->moveToDistance(2.9);
        $this->assertEqualsWithDelta(3.0, $Loop->current(Entity::DISTANCE), PHP_FLOAT_EPSILON);
        $Loop->moveToDistance(3.7);
        $this->assertEqualsWithDelta(3.7, $Loop->current(Entity::DISTANCE), PHP_FLOAT_EPSILON);
    }

    public function testNextDistanceUsesExplicitUnitSystem(): void
    {
        $translator = new FakeTranslator();
        $trackdata = new Entity([
            Entity::DISTANCE => [0.0, 1.0, 1.61, 2.0, 3.22],
        ], $translator);
        $default = new Loop($trackdata, $translator);
        $metric = new Loop($trackdata, $translator);
        $imperial = new Loop($trackdata, $translator);

        $default->nextDistance();
        $metric->nextDistance(new DistanceUnitSystem($translator, DistanceUnitSystem::METRIC));
        $imperial->nextDistance(new DistanceUnitSystem($translator, DistanceUnitSystem::IMPERIAL));

        $this->assertEqualsWithDelta(1.0, $default->distance(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(1.0, $metric->distance(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(1.61, $imperial->distance(), PHP_FLOAT_EPSILON);
    }

    public function testMoveToDistanceStillUsesFirstPointAtOrAfterTarget(): void
    {
        $Loop = new Loop(new Entity([
            Entity::DISTANCE => [0.0, 3.0, 3.2, 3.5, 3.7],
        ]), new FakeTranslator());

        $Loop->moveToDistance(3.4);
        $this->assertEqualsWithDelta(3.5, $Loop->current(Entity::DISTANCE), PHP_FLOAT_EPSILON);
    }

    public function testTimeMove(): void
    {
        $Loop = new Loop(new Entity([
            Entity::TIME => [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10],
        ]), new FakeTranslator());

        $Loop->moveTime(2);
        $this->assertEquals(2, $Loop->current(Entity::TIME));
        $Loop->moveTime(5);
        $this->assertEquals(7, $Loop->current(Entity::TIME));

        $Loop->reset();
        $Loop->moveToTime(7);
        $this->assertEquals(7, $Loop->current(Entity::TIME));
        $Loop->moveToTime(10);
        $this->assertEquals(10, $Loop->current(Entity::TIME));
    }

    public function testMoveToTimeBeforeOrAtUsesPreviousValueForSparseData(): void
    {
        $Loop = new Loop(new Entity([
            Entity::TIME => [0, 569, 608, 642, 680],
        ]), new FakeTranslator());
        $Loop->moveToTimeBeforeOrAt(610);

        $this->assertEquals(608, $Loop->current(Entity::TIME));
    }

    public function testMoveToTimeBeforeOrAtKeepsExactMatch(): void
    {
        $Loop = new Loop(new Entity([
            Entity::TIME => [0, 569, 608, 642],
        ]), new FakeTranslator());
        $Loop->moveToTimeBeforeOrAt(608);

        $this->assertEquals(608, $Loop->current(Entity::TIME));
    }

    public function testMoveToTimeBeforeOrAtAdvancesPastPreviousBoundary(): void
    {
        $Loop = new Loop(new Entity([
            Entity::TIME => [0, 569, 608, 642],
        ]), new FakeTranslator());

        $Loop->moveToTimeBeforeOrAt(610);
        $this->assertEquals(608, $Loop->current(Entity::TIME));

        $Loop->moveToTimeBeforeOrAt(620);
        $this->assertEquals(642, $Loop->current(Entity::TIME));
    }

    public function testDifferenceAfterMoveToTimeBeforeOrAt(): void
    {
        $Loop = new Loop(new Entity([
            Entity::TIME => [0, 569, 608, 642, 680],
        ]), new FakeTranslator());

        $Loop->moveToTimeBeforeOrAt(610);
        // First range: 608 - 0.
        $this->assertEquals(608, $Loop->difference(Entity::TIME));

        $Loop->moveToTimeBeforeOrAt(670);
        // The previous point before 670 is 642.
        // Difference: 642 - 608.
        $this->assertEquals(34, $Loop->difference(Entity::TIME));
    }

    public function testMoveToDistanceBeforeOrAtWithExactMatch(): void
    {
        $Loop = new Loop(new Entity([
            Entity::DISTANCE => [0.0, 3.0, 3.2, 3.5, 3.7],
        ]), new FakeTranslator());

        $Loop->moveToDistanceBeforeOrAt(3.5);
        $this->assertEqualsWithDelta(3.5, $Loop->current(Entity::DISTANCE), PHP_FLOAT_EPSILON);
    }

    public function testMoveToDistanceBeforeOrAtWithTargetBetweenTrackpoints(): void
    {
        $Loop = new Loop(new Entity([
            Entity::DISTANCE => [0.0, 3.0, 3.2, 3.5, 3.7],
        ]), new FakeTranslator());

        $Loop->moveToDistanceBeforeOrAt(3.4);
        $this->assertEqualsWithDelta(3.2, $Loop->current(Entity::DISTANCE), PHP_FLOAT_EPSILON);
    }

    public function testMoveToDistanceBeforeOrAtMustAdvance(): void
    {
        $Loop = new Loop(new Entity([
            Entity::DISTANCE => [0.0, 3.0, 3.2, 3.5, 3.7],
        ]), new FakeTranslator());

        $Loop->moveToDistanceBeforeOrAt(3.4);
        $this->assertEqualsWithDelta(3.2, $Loop->current(Entity::DISTANCE), PHP_FLOAT_EPSILON);

        // Moving to another target with 3.2 as its previous sample must
        // not select 3.2 again. The loop must advance to 3.5.
        $Loop->moveToDistanceBeforeOrAt(3.45);
        $this->assertEqualsWithDelta(3.5, $Loop->current(Entity::DISTANCE), PHP_FLOAT_EPSILON);
    }

    public function testInvalidMoving(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $Loop = new Loop(new Entity(), new FakeTranslator());
        $Loop->moveTime(10);
    }

    public function testInvalidMovingTo(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $Loop = new Loop(new Entity(), new FakeTranslator());
        $Loop->moveToTime(100);
    }

    public function testMoveToTimeBeforeOrAtAtEnd(): void
    {
        $Loop = new Loop(new Entity([
            Entity::TIME => [0, 569, 608, 642, 680],
        ]), new FakeTranslator());

        $Loop->moveToTimeBeforeOrAt(1000);
        $this->assertEquals(680, $Loop->current(Entity::TIME));
        $this->assertTrue($Loop->isAtEnd());
    }

    public function testMoveToTimeBeforeOrAtAfterReset(): void
    {
        $Loop = new Loop(new Entity([
            Entity::TIME => [0, 569, 608, 642, 680],
        ]), new FakeTranslator());

        $Loop->moveToTimeBeforeOrAt(610);
        $this->assertEquals(608, $Loop->current(Entity::TIME));

        $Loop->reset();
        $Loop->moveToTimeBeforeOrAt(650);
        $this->assertEquals(642, $Loop->current(Entity::TIME));
    }

    public function testMoveToTimeBeforeOrAtWithoutTimeData(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $Loop = new Loop(new Entity(), new FakeTranslator());
        $Loop->moveToTimeBeforeOrAt(100);
    }

    public function testMoveToDistanceBeforeOrAtWithoutDistanceData(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $Loop = new Loop(new Entity(), new FakeTranslator());
        $Loop->moveToDistanceBeforeOrAt(1.0);
    }

    public function testMoveToTimeNearestUsesPreviousPointWhenCloser(): void
    {
        $Loop = new Loop(new Entity([
            Entity::TIME => [0, 569, 608, 642, 680],
        ]), new FakeTranslator());

        $Loop->moveToTimeNearest(610);
        $this->assertEquals(608, $Loop->current(Entity::TIME));
    }

    public function testMoveToTimeNearestUsesFollowingPointWhenCloser(): void
    {
        $Loop = new Loop(new Entity([
            Entity::TIME => [0, 569, 608, 642, 680],
        ]), new FakeTranslator());

        $Loop->moveToTimeNearest(635);
        $this->assertEquals(642, $Loop->current(Entity::TIME));
    }

    public function testMoveToTimeNearestKeepsExactMatch(): void
    {
        $Loop = new Loop(new Entity([
            Entity::TIME => [0, 569, 608, 642, 680],
        ]), new FakeTranslator());

        $Loop->moveToTimeNearest(642);
        $this->assertEquals(642, $Loop->current(Entity::TIME));
    }

    public function testDifferenceAfterMoveToTimeNearest(): void
    {
        $Loop = new Loop(new Entity([
            Entity::TIME => [0, 569, 608, 642, 680],
        ]), new FakeTranslator());

        $Loop->moveToTimeNearest(610);
        $this->assertEquals(608, $Loop->difference(Entity::TIME));

        $Loop->moveToTimeNearest(670);
        $this->assertEquals(72, $Loop->difference(Entity::TIME));
    }

    public function testMoveToTimeNearestUsesFollowingPointOnEqualDistance(): void
    {
        $Loop = new Loop(new Entity([
            Entity::TIME => [0, 600, 620],
        ]), new FakeTranslator());

        $Loop->moveToTimeNearest(610);
        $this->assertEquals(620, $Loop->current(Entity::TIME));
    }

    public function testMoveToDistanceNearestUsesPreviousPointWhenCloser(): void
    {
        $Loop = new Loop(new Entity([
            Entity::DISTANCE => [0.0, 3.0, 3.2, 3.5, 3.7],
        ]), new FakeTranslator());

        $Loop->moveToDistanceNearest(3.3);
        $this->assertEqualsWithDelta(3.2, $Loop->current(Entity::DISTANCE), PHP_FLOAT_EPSILON);
    }

    public function testMoveToDistanceNearestUsesFollowingPointWhenCloser(): void
    {
        $Loop = new Loop(new Entity([
            Entity::DISTANCE => [0.0, 3.0, 3.2, 3.5, 3.7],
        ]), new FakeTranslator());

        $Loop->moveToDistanceNearest(3.4);
        $this->assertEqualsWithDelta(3.5, $Loop->current(Entity::DISTANCE), PHP_FLOAT_EPSILON);
    }
}
