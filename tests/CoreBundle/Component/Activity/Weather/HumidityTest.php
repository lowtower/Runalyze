<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Weather;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\Humidity;
use Runalyze\Tests\Fake\FakeTranslator;
use TypeError;

#[Group('default')]
final class HumidityTest extends TestCase
{
    public function testNonNumericValue(): void
    {
        $this->expectException(TypeError::class);
        // @phpstan-ignore argument.type (Intentionally invalid humidity to verify type enforcement.)
        new Humidity(new FakeTranslator(), 'foobar');
    }

    public function testNegativeValue(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Humidity(new FakeTranslator(), -13);
    }

    public function testTooLargeValue(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Humidity(new FakeTranslator(), 123);
    }

    public function testNull(): void
    {
        $Humidity = new Humidity(new FakeTranslator());

        $this->assertEquals(null, $Humidity->value());
        $this->assertSame('', $Humidity->string());
        $this->assertTrue($Humidity->isUnknown());
    }

    public function testValue(): void
    {
        $Humidity = new Humidity(new FakeTranslator(), 73);

        $this->assertEquals(73, $Humidity->value());
        $this->assertEquals(69, $Humidity->set(69)->value());
        $this->assertEquals('69', $Humidity->string(false));
    }
}
