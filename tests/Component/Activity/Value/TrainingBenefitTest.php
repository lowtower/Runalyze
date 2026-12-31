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
        yield 'recovery' => [1, 'Recovery', '#077052'];
        yield 'base' => [2, 'Base', '#077052'];
        yield 'tempo' => [3, 'Tempo', '#b03a0b'];
        yield 'threshold' => [4, 'Threshold', '#b03a0b'];
        yield 'vo2max' => [5, 'VO2max', '#b03a0b'];
        yield 'anaerobic' => [6, 'Anaerobic', '#6439e4'];
        yield 'sprint' => [7, 'Sprint', '#6439e4'];
    }
}
