<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Weather;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\Pressure;
use Runalyze\Tests\Fake\FakeTranslator;
use TypeError;

#[Group('default')]
final class PressureTest extends TestCase
{
    public function testNonNumericValue(): void
    {
        $this->expectException(TypeError::class);
        // @phpstan-ignore argument.type (Intentionally invalid pressure to verify type enforcement.)
        new Pressure(new FakeTranslator(), 'foobar');
    }

    public function testNull(): void
    {
        $Pressure = new Pressure(new FakeTranslator());

        $this->assertEquals(null, $Pressure->value());
        $this->assertSame('', $Pressure->string());
        $this->assertTrue($Pressure->isUnknown());
    }

    public function testValue(): void
    {
        $Pressure = new Pressure(new FakeTranslator(), 1090);

        $this->assertEquals(1090, $Pressure->value());
        $this->assertEquals(1063, $Pressure->set(1063)->value());
        $this->assertEquals('1063', $Pressure->string(false));
    }

    public function testSetterRejectsNonNumericPressure(): void
    {
        $pressure = new Pressure(new FakeTranslator());

        $this->expectException(InvalidArgumentException::class);
        $pressure->set('invalid');
    }
}
