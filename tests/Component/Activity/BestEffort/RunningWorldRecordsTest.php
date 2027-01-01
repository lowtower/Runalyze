<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\BestEffort;

use App\Component\Activity\BestEffort\BestEffortCalculator;
use App\Component\Activity\BestEffort\RunningWorldRecords;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RunningWorldRecordsTest extends TestCase
{
    public function testKnowsTheRecordOfEachStoredDistance(): void
    {
        $this->assertSame([], array_diff(BestEffortCalculator::DISTANCES, array_keys(RunningWorldRecords::TIMES)));
    }

    #[TestWith([10, 104.22])]
    #[TestWith([30, 312.66])]
    #[TestWith([60, 557.75])]
    #[TestWith([7200, 42371.55])]
    public function testLimitsTheDistanceByThePaceOfTheLongestRecordWithinTheDuration(int $duration, float $limit): void
    {
        $this->assertEqualsWithDelta($limit, RunningWorldRecords::distanceLimit($duration), 0.01);
    }
}
