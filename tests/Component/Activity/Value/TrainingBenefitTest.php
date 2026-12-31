<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\Value;

use App\Component\Activity\Value\TrainingBenefit;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class TrainingBenefitTest extends TestCase
{
    #[DataProvider('fitValues')]
    public function testLabelAndColorOfFitValues(int $value, string $label, string $color): void
    {
        $benefit = TrainingBenefit::from($value);

        $this->assertSame($label, $benefit->trans(new FakeTranslator()));
        $this->assertSame($color, $benefit->color());
    }

    /**
     * @return iterable<string, array{int, string, string}>
     */
    public static function fitValues(): iterable
    {
        yield 'recovery' => [1, 'Recovery', 'var(--color-success)'];
        yield 'base' => [2, 'Base', 'var(--color-success)'];
        yield 'tempo' => [3, 'Tempo', 'var(--color-warning)'];
        yield 'threshold' => [4, 'Threshold', 'var(--color-warning)'];
        yield 'vo2max' => [5, 'VO2max', 'var(--color-warning)'];
        yield 'anaerobic' => [6, 'Anaerobic', 'var(--color-primary)'];
        yield 'sprint' => [7, 'Sprint', 'var(--color-primary)'];
    }
}
