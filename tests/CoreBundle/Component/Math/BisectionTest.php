<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Math;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Math\Bisection;

#[Group('default')]
final class BisectionTest extends TestCase
{
    /**
     * @param \Closure(float): float $function
     */
    #[DataProvider('functions')]
    public function testArgumentIsApproximated(\Closure $function, float $target, float $lower, float $upper, float $expected): void
    {
        $this->assertEqualsWithDelta($expected, new Bisection($function)->solve($target, $lower, $upper), 0.01);
    }

    /**
     * @return iterable<string, array{\Closure(float): float, float, float, float, float}>
     */
    public static function functions(): iterable
    {
        yield 'solution in the middle' => [
            static fn (float $x): float => $x,
            5.0,
            0.0,
            10.0,
            5.0,
        ];
        yield 'increasing' => [
            static fn (float $x): float => $x ** 3 + 6,
            7.0,
            -50.0,
            20.0,
            1.0,
        ];
        yield 'decreasing' => [
            static fn (float $x): float => 10 - $x,
            9.0,
            0.0,
            10.0,
            1.0,
        ];
    }

    public function testNumberOfIterationsIsLimited(): void
    {
        $bisection = new Bisection(static fn (float $x): float => $x, maximumIterations: 4);

        $this->assertSame(0.9375, $bisection->solve(1.0, 0.0, 10.0));
    }
}
