<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Value;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\TrainingBenefit;
use Runalyze\Tests\Fake\FakeTranslator;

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
        yield 'recovery' => [1, 'Recovery', '#0aa476'];
        yield 'base' => [2, 'Base', '#0aa476'];
        yield 'tempo' => [3, 'Tempo', '#f27019'];
        yield 'threshold' => [4, 'Threshold', '#f27019'];
        yield 'vo2max' => [5, 'VO2max', '#f27019'];
        yield 'anaerobic' => [6, 'Anaerobic', '#6439e4'];
        yield 'sprint' => [7, 'Sprint', '#6439e4'];
    }
}
