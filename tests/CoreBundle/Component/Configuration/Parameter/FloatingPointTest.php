<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration\Parameter;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\FloatingPoint;

#[Group('default')]
final class FloatingPointTest extends TestCase
{
    public function testSetFromString(): void
    {
        $object = new FloatingPoint(3.14);

        $this->assertEqualsWithDelta(3.14, $object->value(), PHP_FLOAT_EPSILON);
        $this->assertEquals('3.14', $object->valueAsString());

        $object->set(5);
        $this->assertEquals(5, $object->value());
        $this->assertEquals('5', $object->valueAsString());

        $object->setFromString('17');
        $this->assertEquals(17, $object->value());
    }

    public function testMinMaxOptions(): void
    {
        $object = new FloatingPoint(1.23, min: 1.0, max: 2.0);
        $this->assertEqualsWithDelta(1.23, $object->value(), PHP_FLOAT_EPSILON);

        $object->set(0.12);
        $this->assertEqualsWithDelta(1.0, $object->value(), PHP_FLOAT_EPSILON);

        $object->set(2.34);
        $this->assertEqualsWithDelta(2.0, $object->value(), PHP_FLOAT_EPSILON);
    }

    public function testEmptyStringForNotNull(): void
    {
        $object = new FloatingPoint(3.0);
        $object->setFromString('');

        $this->assertNotNull($object->value());
        $this->assertNotSame('', $object->valueAsString());
    }

    public function testEmptyStringForNull(): void
    {
        $object = new FloatingPoint(3.0, nullable: true);
        $object->setFromString('');

        $this->assertNull($object->value());
        $this->assertSame('', $object->valueAsString());
    }

    public function testNullIsReplacedByTheMinimumIfItIsNotAllowed(): void
    {
        $object = new FloatingPoint(3.0, min: 1.0);
        $object->set(null);

        $this->assertSame(1.0, $object->value());
    }

    public function testCommaIsAcceptedAsDecimalSeparator(): void
    {
        $object = new FloatingPoint(null, nullable: true);
        $object->setFromString('0,85');

        $this->assertSame(0.85, $object->value());
    }
}
