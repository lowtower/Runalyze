<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Form\Type;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Form\Type\ElevationType;
use Runalyze\Metrics\Distance\Unit\Meter;

#[Group('default')]
final class ElevationTypeTest extends TestCase
{
    #[DataProvider('submittedElevations')]
    public function testSubmittedElevationIsConvertedToMeters(string $submitted, float $expected): void
    {
        $type = new ElevationType(new Meter());

        $this->assertEqualsWithDelta($expected, $type->reverseTransform($submitted), 0.000001);
    }

    public function testMissingElevationStaysEmpty(): void
    {
        $type = new ElevationType(new Meter());

        $this->assertSame('', $type->transform(null));
        $this->assertNull($type->reverseTransform(null));
    }

    public function testFlatActivityKeepsItsZeroElevation(): void
    {
        $type = new ElevationType(new Meter());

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
