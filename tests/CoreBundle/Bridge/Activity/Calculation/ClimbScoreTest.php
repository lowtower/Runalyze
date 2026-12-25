<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Bridge\Activity\Calculation;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\ClimbScore;

#[Group('default')]
final class ClimbScoreTest extends TestCase
{
    /**
     * @param float[] $fietsIndices
     */
    #[DataProvider('routes')]
    public function testScore(array $fietsIndices, float $distance, float $percentageFlat, float $expected): void
    {
        $this->assertEqualsWithDelta($expected, new ClimbScore()->calculate($fietsIndices, $distance, $percentageFlat), 0.01);
    }

    /**
     * @return iterable<string, array{float[], float, float, float}>
     */
    public static function routes(): iterable
    {
        yield 'cycling tour in Switzerland' => [[0.6, 0.3, 7.7, 5.9, 0.6, 2.8], 105.8, 0.43, 5.87];
        yield 'no climbs' => [[], 20.0, 0.0, 1.17];
        yield 'small climb' => [[0.5], 20.0, 0.0, 2.0];
        yield 'several climbs' => [[0.5, 2.0], 20.0, 0.0, 4.0];
        yield 'same climbs on a longer route' => [[1.0, 4.0], 80.0, 0.0, 4.0];
        yield 'same climbs on a shorter route' => [[0.5, 2.0], 0.01, 0.0, 4.0];
        yield 'half of the route is flat' => [[2.5], 20.0, 0.5, 3.29];
        yield 'completely flat' => [[2.5], 20.0, 1.0, 0.0];
        yield 'highest score' => [[30.5], 20.0, 0.0, 10.0];
        yield 'limited score' => [[100.0], 20.0, 0.0, 10.0];
    }
}
