<?php

declare(strict_types=1);

namespace Runalyze\Model\Activity\Splits;

use PHPUnit\Framework\Attributes\Group;

#[Group('default')]
final class CompletorForDistanceTest extends \PHPUnit\Framework\TestCase
{
    public function testCompletor(): void
    {
        $Splits = new Entity([
            new Split(0, 300),
            new Split(0, 300),
        ]);

        $Completor = new CompletorForDistance(
            $Splits,
            [100, 200, 300, 400, 500, 600],
            [0.3, 0.6, 1.0, 1.4, 1.9, 2.3]
        );
        $Completor->completeSplits();

        $this->assertEqualsWithDelta(1.0, $Splits->at(0)->distance(), 0.0001);
        $this->assertEqualsWithDelta(1.3, $Splits->at(1)->distance(), 0.0001);
    }
}
