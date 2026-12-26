<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Performance;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Performance\Monotony;

#[Group('default')]
final class MonotonyTest extends TestCase
{
    public function testEmptyArray(): void
    {
        $monotony = new Monotony([], 0.0);

        $this->assertSame(0.0, $monotony->value());
    }

    public function testSingleValue(): void
    {
        $monotony = new Monotony([1, 1, 1, 1, 1, 1, 1], 0.0);

        $this->assertSame(10.0, $monotony->value());
    }

    public function testSimpleExample(): void
    {
        $monotony = new Monotony([0, 20, 10, 10, 10, 10, 10], 0.0);

        $this->assertSame(10 / sqrt(200 / 7), $monotony->value());
        $this->assertSame(7 * 10 * 10 / sqrt(200 / 7), $monotony->trainingStrain());
    }

    public function testAnotherSimpleExample(): void
    {
        $monotony = new Monotony([5, 15, 20, 20, 20, 25, 35], 0.0);

        $this->assertEqualsWithDelta(20 / 8.45, $monotony->value(), 0.01);
        $this->assertEqualsWithDelta(7 * 20 * 20 / 8.45, $monotony->trainingStrain(), 0.1);
    }

    public function testEmptyDays(): void
    {
        $withZeroes = new Monotony([0, 0, 0, 10, 20, 30, 40], 0.0);

        $withoutZeroes = new Monotony([10, 20, 30, 40], 0.0);

        $this->assertEqualsWithDelta($withZeroes->value(), $withoutZeroes->value(), 0.000001);
        $this->assertEqualsWithDelta($withZeroes->trainingStrain(), $withoutZeroes->trainingStrain(), 0.000001);
    }

    /**
     * @param list<int> $trimp
     */
    #[DataProvider('monotonyPercentages')]
    public function testMonotonyAsPercentage(array $trimp, float $expected): void
    {
        $monotony = new Monotony($trimp, 0.0);

        $this->assertEqualsWithDelta($expected, $monotony->valueAsPercentage(), 0.01);
    }

    /**
     * @return iterable<string, array{list<int>, float}>
     */
    public static function monotonyPercentages(): iterable
    {
        yield 'no training' => [[], 0.0];
        yield 'below the critical value' => [[0, 20, 10, 10, 10, 10, 10], 46.77];
        yield 'above the critical value' => [[5, 15, 20, 20, 20, 25, 35], 52.29];
        yield 'always the same' => [[1, 1, 1, 1, 1, 1, 1], 100.0];
    }

    #[DataProvider('strainPercentages')]
    public function testTrainingStrainAsPercentage(float $maximumPerDay, float $expected): void
    {
        $monotony = new Monotony([0, 20, 10, 10, 10, 10, 10], $maximumPerDay);

        $this->assertEqualsWithDelta($expected, $monotony->trainingStrainAsPercentage(), 0.01);
    }

    /**
     * @return iterable<string, array{float, float}>
     */
    public static function strainPercentages(): iterable
    {
        yield 'below the maximum' => [20.0, 93.54];
        yield 'above the maximum' => [10.0, 100.0];
        yield 'no maximum' => [0.0, 0.0];
    }
}
