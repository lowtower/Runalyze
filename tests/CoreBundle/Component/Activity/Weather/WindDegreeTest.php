<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Weather;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WindDegree;
use Runalyze\Tests\Fake\FakeTranslator;
use TypeError;

#[Group('default')]
final class WindDegreeTest extends TestCase
{
    public function testNonNumericValue(): void
    {
        $this->expectException(TypeError::class);
        // @phpstan-ignore argument.type (Intentionally invalid wind direction to verify type enforcement.)
        new WindDegree(new FakeTranslator(), 'foobar');
    }

    public function testNull(): void
    {
        $Degrees = new WindDegree(new FakeTranslator());

        $this->assertEquals(null, $Degrees->value());
        $this->assertSame('', $Degrees->string());
        $this->assertTrue($Degrees->isUnknown());
    }

    public function testValue(): void
    {
        $Degrees = new WindDegree(new FakeTranslator(), 120);

        $this->assertEquals(120, $Degrees->value());
        $this->assertEquals(180, $Degrees->set(180)->value());
        $this->assertEquals('180', $Degrees->string(false));
    }

    public function testNonNumericValueOnSet(): void
    {
        $Degrees = new WindDegree(new FakeTranslator(), 120);

        $this->expectException(InvalidArgumentException::class);

        // @phpstan-ignore argument.type (Intentionally invalid wind direction to verify runtime validation.)
        $Degrees->set('foobar');
    }

    public function testLabel(): void
    {
        $Degrees = new WindDegree(new FakeTranslator());

        $this->assertSame('Wind Degree', $Degrees->label());
    }
}
