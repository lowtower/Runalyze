<?php

declare(strict_types=1);

namespace Runalyze\View\Icon;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class EffectiveVO2maxIconTest extends TestCase
{
    #[DataProvider('directionCases')]
    public function testDirectionUsesTheExplicitShape(float $value, ?float $shape, string $direction): void
    {
        $this->assertStringContainsString($direction, new EffectiveVO2maxIcon($value, $shape)->code());
    }

    /**
     * @return iterable<string, array{float, ?float, string}>
     */
    public static function directionCases(): iterable
    {
        yield 'default shape' => [50.0, null, EffectiveVO2maxIcon::DIRECTION_UP];
        yield 'above shape' => [54.0, 50.0, EffectiveVO2maxIcon::DIRECTION_UP];
        yield 'slightly above shape' => [52.0, 50.0, EffectiveVO2maxIcon::DIRECTION_UP_HALF];
        yield 'at shape' => [50.0, 50.0, EffectiveVO2maxIcon::DIRECTION_RIGHT];
        yield 'slightly below shape' => [48.0, 50.0, EffectiveVO2maxIcon::DIRECTION_DOWN_HALF];
        yield 'below shape' => [46.0, 50.0, EffectiveVO2maxIcon::DIRECTION_DOWN];
    }
}
