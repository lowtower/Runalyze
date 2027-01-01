<?php

declare(strict_types=1);

namespace App\Tests\Component\Math;

use App\Component\Math\SubSegmentMaximization;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class SubSegmentMaximizationTest extends TestCase
{
    public function testConstructorThrowsWhenDataIsEmpty(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Input data must not be empty.');

        new SubSegmentMaximization([], [], [3]);
    }

    public function testConstructorThrowsWhenSegmentLengthsIsEmpty(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Input data must not be empty.');

        new SubSegmentMaximization([1, 2, 3], [1, 1, 1], []);
    }

    public function testConstructorThrowsWhenDataAndIndexDataSizesDiffer(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Input data and index data must be of same size.');

        new SubSegmentMaximization([1, 2, 3], [1, 1], [3]);
    }

    public function testMaximizeHandlesMoreSegmentLengthsThanDataPoints(): void
    {
        $instance = new SubSegmentMaximization([1, 2, 3], [1, 1, 1], [1, 2, 3, 4, 5]);

        $instance->maximize();

        $this->assertFalse($instance->hasMaximumForLengthIndex(3));
        $this->assertEqualsWithDelta(3.0, $instance->getMaximumForLengthIndex(0), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(5.0, $instance->getMaximumForLengthIndex(1), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(6.0, $instance->getMaximumForLengthIndex(2), PHP_FLOAT_EPSILON);
    }

    public function testMaximizeFindsExpectedWindowForEquidistantData(): void
    {
        $data = [1, 5, 2, 8, 1, 1, 9, 2];
        $index = array_fill(0, 8, 1);

        $instance = new SubSegmentMaximization($data, $index, [3]);
        $instance->maximize();

        $this->assertTrue($instance->hasMaximumForLengthIndex(0));
        $this->assertEqualsWithDelta(15.0, $instance->getMaximumForLengthIndex(0), PHP_FLOAT_EPSILON);
        $this->assertSame([1, 3], $instance->getIndizesOfMaximumForLengthIndex(0));
    }

    public function testMaximizeReportsNoMaximumWhenTargetLengthIsNeverReached(): void
    {
        $instance = new SubSegmentMaximization([1, 1], [1, 1], [10]);
        $instance->maximize();

        $this->assertFalse($instance->hasMaximumForLengthIndex(0));
        $this->assertSame([false, false], $instance->getIndizesOfMaximumForLengthIndex(0));
    }

    public function testMaximizeReturnsExactSumWhenWindowLengthMatchesTargetExactly(): void
    {
        $instance = new SubSegmentMaximization([10, 10, 10], [1, 1, 1], [3]);
        $instance->maximize();

        $this->assertEqualsWithDelta(30.0, $instance->getMaximumForLengthIndex(0), PHP_FLOAT_EPSILON);
    }

    public function testMaximizeInterpolatesValueDownForOverlengthWindows(): void
    {
        $instance = new SubSegmentMaximization([100], [20], [10]);
        $instance->maximize();

        $this->assertEqualsWithDelta(50.0, $instance->getMaximumForLengthIndex(0), PHP_FLOAT_EPSILON);
    }

    public function testMinimizeFindsExpectedMinimalWindow(): void
    {
        $data = [5, 1, 8, 2, 1, 9];
        $index = array_fill(0, 6, 1);

        $instance = new SubSegmentMaximization($data, $index, [3]);
        $instance->minimize();

        $this->assertTrue($instance->hasMaximumForLengthIndex(0));
        $this->assertEqualsWithDelta(11.0, $instance->getMaximumForLengthIndex(0), PHP_FLOAT_EPSILON);
        $this->assertSame([1, 3], $instance->getIndizesOfMaximumForLengthIndex(0));
    }

    public function testMinimizeReportsNoMaximumWhenTargetLengthIsNeverReached(): void
    {
        $instance = new SubSegmentMaximization([1, 1], [1, 1], [10]);
        $instance->minimize();

        $this->assertFalse($instance->hasMaximumForLengthIndex(0));
    }

    public function testMaximizeTracksMultipleSegmentLengthsIndependently(): void
    {
        $data = [1, 5, 2, 8, 1, 1, 9, 2, 3, 4];
        $index = array_fill(0, 10, 1);

        $instance = new SubSegmentMaximization($data, $index, [3, 5]);
        $instance->maximize();

        $this->assertEqualsWithDelta(15.0, $instance->getMaximumForLengthIndex(0), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(21.0, $instance->getMaximumForLengthIndex(1), PHP_FLOAT_EPSILON);
    }

    public function testShorterSegmentIsPreferredIfItStillReachesTheLength(): void
    {
        $instance = new SubSegmentMaximization([1, 1, 1, 1], [1, 1, 3, 3], [6]);
        $instance->minimize();

        $this->assertEqualsWithDelta(2.0, $instance->getMaximumForLengthIndex(0), PHP_FLOAT_EPSILON);
        $this->assertSame([2, 3], $instance->getIndizesOfMaximumForLengthIndex(0));
    }
}
