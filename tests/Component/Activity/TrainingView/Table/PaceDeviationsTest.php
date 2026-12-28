<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\TrainingView\Table;

use App\Component\Activity\TrainingView\Table\PaceDeviations;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class PaceDeviationsTest extends TestCase
{
    /**
     * @param array<int, int|null> $paces
     * @param array<int, int|null> $expected
     */
    #[TestWith([[400, 300, 250], 300, [-100, 0, 50]], 'largest difference fills the bar')]
    #[TestWith([[303, 297], 300, [-10, 10]], 'even pace has short bars')]
    #[TestWith([[null, 0, 270], 300, [null, null, 100]], 'laps without pace have no bar')]
    #[TestWith([[300, null], 0, [null, null]], 'no reference')]
    #[TestWith([[], 300, []], 'no laps')]
    public function testPacesAreComparedWithTheReference(array $paces, int $reference, array $expected): void
    {
        $this->assertSame($expected, PaceDeviations::percentages($paces, $reference));
    }
}
