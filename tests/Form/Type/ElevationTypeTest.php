<?php

declare(strict_types=1);

namespace App\Tests\Form\Type;

use App\Component\Unit\DistanceUnit;
use App\Form\Type\ElevationType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class ElevationTypeTest extends TestCase
{
    #[DataProvider('submittedElevations')]
    public function testSubmittedElevationIsConvertedToMeters(string $submitted, float $expected): void
    {
        $type = new ElevationType(DistanceUnit::Meter);

        $this->assertEqualsWithDelta($expected, $type->reverseTransform($submitted), 0.000001);
    }

    public function testMissingElevationStaysEmpty(): void
    {
        $type = new ElevationType(DistanceUnit::Meter);

        $this->assertSame('', $type->transform(null));
        $this->assertNull($type->reverseTransform(null));
    }

    public function testFlatActivityKeepsItsZeroElevation(): void
    {
        $type = new ElevationType(DistanceUnit::Meter);

        $this->assertSame('0', $type->transform(0));
        $this->assertSame(0.0, $type->reverseTransform('0'));
    }

    /**
     * @return iterable<string, array{string, float}>
     */
    public static function submittedElevations(): iterable
    {
        yield 'integer' => ['120', 120.0];
        yield 'decimal point' => ['120.6', 120.6];
        yield 'decimal comma' => ['120,6', 120.6];
    }
}
