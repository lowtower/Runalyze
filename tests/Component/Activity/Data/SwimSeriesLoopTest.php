<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\Data;

use App\Component\Activity\Data\SwimSeries;
use App\Component\Activity\Data\SwimSeriesLoop;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class SwimSeriesLoopTest extends TestCase
{
    public function testSwimdataLoop(): void
    {
        $Loop = new SwimSeriesLoop(new SwimSeries([
            SwimSeries::STROKE => [25, 20, 15, 20],
            SwimSeries::STROKETYPE => [2, 2, 2, 2],
        ]));

        $Loop->nextStep();
        $this->assertSame(20, $Loop->stroke());
        $this->assertSame(2, $Loop->stroketype());

        $Loop->setStepSize(2);
        $Loop->nextStep();
        $this->assertSame(20, $Loop->stroke());
        $this->assertSame(2, $Loop->stroketype());

        $Loop->nextStep();
        $this->assertTrue($Loop->isAtEnd());
    }
}
