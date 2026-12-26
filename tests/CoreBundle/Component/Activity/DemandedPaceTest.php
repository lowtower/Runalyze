<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\DemandedPace;

#[Group('default')]
final class DemandedPaceTest extends TestCase
{
    #[TestWith(['', 0.0])]
    #[TestWith(['No pace here', 0.0])]
    #[TestWith(['Wrong pattern for 3:20', 0.0])]
    #[TestWith(['Correct pattern in 3:20', 200.0])]
    #[TestWith(['6x1000m in 3:20, 400m pauses', 200.0])]
    #[TestWith(['And with hours in 1:23:45?', 5025.0])]
    #[TestWith(['And multiple times in 3:20 and 4:20?', 200.0])]
    #[TestWith(['16 TDL [4* 4.000 in 4:38|4:27|4:14|4:01]', 278.0])]
    #[TestWith(['18 TDL [3* 6.000 in 4:14|4:07|4:02]', 254.0])]
    public function testPaceIsReadFromTheTitle(string $title, float $secondsPerKilometer): void
    {
        $this->assertSame($secondsPerKilometer, DemandedPace::fromTitle($title));
    }
}
