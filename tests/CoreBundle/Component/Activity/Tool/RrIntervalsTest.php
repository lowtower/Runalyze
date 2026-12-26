<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Tool;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Tool\RrIntervals;

#[Group('default')]
final class RrIntervalsTest extends TestCase
{
    /**
     * @param list<int> $expected
     * @param array<int, int|numeric-string|null> $recorded
     */
    #[DataProvider('recordedIntervals')]
    public function testRemovesMeasurementErrors(array $expected, float $anomalies, array $recorded): void
    {
        $rrIntervals = new RrIntervals($recorded);

        $this->assertEquals($expected, $rrIntervals->intervals);
        $this->assertEqualsWithDelta($anomalies, $rrIntervals->anomalies, 0.0001);
    }

    /**
     * @return iterable<string, array{list<int>, float, array<int, int|numeric-string|null>}>
     */
    public static function recordedIntervals(): iterable
    {
        yield 'no intervals' => [[], 0.0, []];
        yield 'only zeros' => [[], 1.0, [0, 0, 0]];
        yield 'no errors' => [[500, 510, 530], 0.0, [500, 510, 530]];
        yield 'outliers differ from both neighbours' => [[300, 350, 400, 400, 350, 300], 0.25, [300, 350, 400, 701, 99, 400, 350, 300]];
        yield 'jump is similar to the following interval' => [[300, 350, 400, 800, 750, 700], 0.0, [300, 350, 400, 800, 750, 700]];
        yield 'interval at the maximum' => [[1300, 1300], 1 / 3, [1300, 2000, 1300]];
        yield 'interval below the maximum' => [[1300, 1999, 1300], 0.0, [1300, 1999, 1300]];
        yield 'zeros and gaps are no anomalies' => [[500, 510], 0.0, [500, 0, null, 510]];
        yield 'stored strings' => [[333, 337, 330], 0.25, ['333', '337', '330', '5123']];
    }
}
