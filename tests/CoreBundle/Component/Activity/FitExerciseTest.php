<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\FitExercise;

#[Group('default')]
final class FitExerciseTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string|null, string}>
     */
    public static function sets(): iterable
    {
        yield 'categories only' => ['7,65534,0', null, 'curl, bench_press'];
        yield 'categories with exercises' => ['30,21,65534', '65535,8,65535', 'triceps_extension, ez_bar_pullover'];
        yield 'the same exercise repeated' => ['2,2,2', '12,12,12', 'jumping_jacks'];
        yield 'one exercise repeated' => ['30,21,30', '65535,8,65535', 'triceps_extension, ez_bar_pullover'];
        yield 'too few exercises' => ['30,21,65534', '65535', 'triceps_extension, pull_up'];
        yield 'nothing known' => ['65534,65535', null, 'unknown'];
    }

    #[DataProvider('sets')]
    public function testNamesOfSet(string $categories, ?string $exercises, string $expected): void
    {
        $this->assertSame($expected, FitExercise::namesOf($categories, $exercises));
    }

    /**
     * @return iterable<string, array{int, int, string|null}>
     */
    public static function exercises(): iterable
    {
        yield 'category without exercise' => [9, 0, 'flye'];
        yield 'calf raise' => [1, 11, 'single_leg_decline_push_up'];
        yield 'hip raise' => [10, 1, 'barbell_hip_thrust_with_bench'];
        yield 'triceps extension' => [30, 40, 'weighted_dip'];
        yield 'unknown exercise' => [1, 99, 'calf_raise'];
        yield 'unused exercise' => [27, 65535, 'sit_up'];
        yield 'undefined category' => [666, 0, null];
        yield 'unknown category' => [65534, 0, null];
    }

    #[DataProvider('exercises')]
    public function testNameOfExercise(int $category, int $exercise, ?string $expected): void
    {
        $this->assertSame($expected, FitExercise::nameOf($category, $exercise));
    }
}
