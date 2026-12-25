<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\VO2maxTrend;

#[Group('default')]
final class VO2maxTrendTest extends TestCase
{
    #[DataProvider('provideVO2maxAndShape')]
    public function testVO2maxIsComparedWithTheShape(float $vo2max, float $shape, VO2maxTrend $expected): void
    {
        $this->assertSame($expected, VO2maxTrend::compare($vo2max, $shape));
    }

    /**
     * @return iterable<string, array{float, float, VO2maxTrend}>
     */
    public static function provideVO2maxAndShape(): iterable
    {
        yield 'unknown shape' => [50.0, 0.0, VO2maxTrend::MuchHigher];
        yield 'above shape' => [54.0, 50.0, VO2maxTrend::MuchHigher];
        yield 'slightly above shape' => [52.0, 50.0, VO2maxTrend::Higher];
        yield 'at shape' => [50.0, 50.0, VO2maxTrend::Equal];
        yield 'slightly below shape' => [48.0, 50.0, VO2maxTrend::Lower];
        yield 'below shape' => [46.0, 50.0, VO2maxTrend::MuchLower];
    }

    public function testIcon(): void
    {
        $this->assertSame('<i class="fa fa-fw vo2max-icon small fa-arrow-right"></i>', VO2maxTrend::Equal->icon());
        $this->assertSame(
            '<i class="fa fa-fw vo2max-icon small fa-arrow-down unimportant" rel="tooltip" title="46.00"></i>',
            VO2maxTrend::MuchLower->icon('46.00', true)
        );
    }
}
