<?php

declare(strict_types=1);

namespace Runalyze\Model\Activity\Splits;

use PHPUnit\Framework\Attributes\Group;

#[Group('default')]
final class CompletorForTimeTest extends \PHPUnit\Framework\TestCase
{
    public function testCompletor(): void
    {
        $Splits = new Entity([
            new Split(1.0, 0),
            new Split(1.3, 0),
        ]);

        $Completor = new CompletorForTime(
            $Splits,
            [100, 200, 300, 400, 550, 650],
            [0.3, 0.6, 1.0, 1.4, 1.9, 2.3]
        );
        $Completor->completeSplits();

        $this->assertSame(300, $Splits->at(0)->time());
        $this->assertSame(350, $Splits->at(1)->time());
    }
}
