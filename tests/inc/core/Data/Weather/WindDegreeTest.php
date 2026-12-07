<?php

declare(strict_types=1);

namespace Runalyze\Data\Weather;

final class WindDegreeTest extends \PHPUnit\Framework\TestCase
{
    public function testNonNumericValue(): void
    {
        $this->expectException(\TypeError::class);
        // @phpstan-ignore argument.type (Intentionally invalid wind direction to verify type enforcement.)
        new WindDegree('foobar');
    }

    public function testNull(): void
    {
        $Degrees = new WindDegree();

        $this->assertEquals(null, $Degrees->value());
        $this->assertSame('', $Degrees->string());
        $this->assertTrue($Degrees->isUnknown());
    }

    public function testValue(): void
    {
        $Degrees = new WindDegree(120);

        $this->assertEquals(120, $Degrees->value());
        $this->assertEquals(180, $Degrees->set(180)->value());
        $this->assertEquals('180', $Degrees->string(false));
    }

    public function testNonNumericValueOnSet(): void
    {
        $Degrees = new WindDegree(120);

        $this->expectException(\InvalidArgumentException::class);

        // @phpstan-ignore argument.type (Intentionally invalid wind direction to verify runtime validation.)
        $Degrees->set('foobar');
    }

    public function testLabel(): void
    {
        $Degrees = new WindDegree();

        $this->assertSame('Wind Degree', $Degrees->label());
    }
}
