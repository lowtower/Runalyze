<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Value;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\SelfEvaluationFeeling;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class SelfEvaluationFeelingTest extends TestCase
{
    #[DataProvider('fitValues')]
    public function testValuesOfFitFiles(int $value, ?SelfEvaluationFeeling $expected): void
    {
        $this->assertSame($expected, SelfEvaluationFeeling::tryFromFit($value));
    }

    /**
     * @return iterable<string, array{int, ?SelfEvaluationFeeling}>
     */
    public static function fitValues(): iterable
    {
        yield '0 percent' => [0, SelfEvaluationFeeling::VeryWeak];
        yield '25 percent' => [25, SelfEvaluationFeeling::Weak];
        yield '50 percent' => [50, SelfEvaluationFeeling::Normal];
        yield '75 percent' => [75, SelfEvaluationFeeling::Strong];
        yield '100 percent' => [100, SelfEvaluationFeeling::VeryStrong];
        yield '1 of 5' => [1, SelfEvaluationFeeling::VeryWeak];
        yield '2 of 5' => [2, SelfEvaluationFeeling::Weak];
        yield '3 of 5' => [3, SelfEvaluationFeeling::Normal];
        yield '4 of 5' => [4, SelfEvaluationFeeling::Strong];
        yield '5 of 5' => [5, SelfEvaluationFeeling::VeryStrong];
        yield 'between two steps' => [30, null];
        yield 'above maximum' => [101, null];
        yield 'negative' => [-1, null];
    }

    #[DataProvider('labels')]
    public function testLabelAndEmoji(SelfEvaluationFeeling $feeling, string $label, string $emoji): void
    {
        $this->assertSame($label, $feeling->trans(new FakeTranslator()));
        $this->assertSame($emoji, $feeling->emoji());
    }

    /**
     * @return iterable<string, array{SelfEvaluationFeeling, string, string}>
     */
    public static function labels(): iterable
    {
        yield 'very weak' => [SelfEvaluationFeeling::VeryWeak, 'Very weak', '😞'];
        yield 'weak' => [SelfEvaluationFeeling::Weak, 'Weak', '😦'];
        yield 'normal' => [SelfEvaluationFeeling::Normal, 'Normal', '😐'];
        yield 'strong' => [SelfEvaluationFeeling::Strong, 'Strong', '🙂'];
        yield 'very strong' => [SelfEvaluationFeeling::VeryStrong, 'Very strong', '😀'];
    }
}
