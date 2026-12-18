<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Weather;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\CardinalDirection;
use Runalyze\Tests\Fake\FakeTranslator;
use TypeError;

#[Group('default')]
final class CardinalDirectionTest extends TestCase
{
    public function testNonNumericValue(): void
    {
        $this->expectException(TypeError::class);
        // @phpstan-ignore argument.type (Intentionally invalid direction to verify type enforcement.)
        new CardinalDirection('foobar', new FakeTranslator());
    }

    public function testValue(): void
    {
        $Direction = new CardinalDirection(90.5, new FakeTranslator());

        $this->assertEqualsWithDelta(90.5, $Direction->value(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(12.3, $Direction->setDegree(12.3)->value(), PHP_FLOAT_EPSILON);
    }

    public function testDirections(): void
    {
        $directionsToTest = [
            'N' => [337.5, 359, 0, 10, 22.4],
            'NE' => [22.5, 45, 67.4],
            'E' => [67.5, 80, 112.4],
            'SE' => [112.5, 140, 157.4],
            'S' => [157.5, 180, 202.4],
            'SW' => [202.5, 230, 247.4],
            'W' => [247.5, 260, 292.4],
            'NW' => [292.5, 310, 337.4],
        ];

        foreach ($directionsToTest as $string => $values) {
            foreach ($values as $degrees) {
                $this->assertEquals($string, CardinalDirection::getDirection($degrees, new FakeTranslator()), 'Mismatch for ' . $degrees . '°');
            }
        }
    }
}
