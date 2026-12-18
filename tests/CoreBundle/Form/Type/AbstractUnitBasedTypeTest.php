<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Form\Type;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Runalyze\Bundle\CoreBundle\Form\Type\AbstractUnitBasedType;
use Runalyze\Bundle\CoreBundle\Form\Type\WeightType;
use Runalyze\Metrics\Common\Unit\None;
use Runalyze\Metrics\Weight\Unit\AbstractWeightUnit;
use Runalyze\Metrics\Weight\Unit\Kilogram;
use Runalyze\Metrics\Weight\Unit\Pounds;
use Runalyze\Metrics\Weight\Unit\Stones;

#[Group('default')]
final class AbstractUnitBasedTypeTest extends \PHPUnit\Framework\TestCase
{
    protected AbstractUnitBasedType $Type;

    protected function setUp(): void
    {
        $this->Type = new class(new None()) extends AbstractUnitBasedType {};
    }

    public function testTransform(): void
    {
        $this->assertSame('', $this->Type->transform(null));
        $this->assertEquals('1.2', $this->Type->transform(1.234));
        $this->assertEquals('1234.5', $this->Type->transform(1234.5));
        $this->assertEquals('7.7', $this->Type->transform('7.69'));
    }

    public function testReverseTransform(): void
    {
        $this->assertEquals(null, $this->Type->reverseTransform(null));
        $this->assertEqualsWithDelta(1.23, $this->Type->reverseTransform('1.23'), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(7.69, $this->Type->reverseTransform('7,69'), PHP_FLOAT_EPSILON);
    }

    #[DataProvider('weightUnits')]
    public function testWeightFormConversion(AbstractWeightUnit $unit, string $displayedWeight, float $kilogramsForTenUnits): void
    {
        $type = new WeightType($unit);

        $this->assertSame($displayedWeight, $type->transform(75.5));
        $this->assertEqualsWithDelta($kilogramsForTenUnits, $type->reverseTransform('10,0'), 0.00001);
        $this->assertSame('', $type->transform(null));
        $this->assertNull($type->reverseTransform(null));
    }

    /**
     * @return iterable<string, array{AbstractWeightUnit, string, float}>
     */
    public static function weightUnits(): iterable
    {
        yield 'kilograms' => [new Kilogram(), '75.5', 10.0];
        yield 'pounds' => [new Pounds(), '166.4', 10 / 2.204622];
        yield 'stones' => [new Stones(), '11.9', 10 / 0.157473];
    }

    public function testWeightFormDoesNotGroupThousandsAndAcceptsDecimalCommas(): void
    {
        $type = new WeightType(new Kilogram());

        $this->assertSame('1234.5', $type->transform(1234.5));
        $this->assertSame(75.5, $type->reverseTransform('75,5'));
    }
}
