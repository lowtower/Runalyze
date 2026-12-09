<?php

declare(strict_types=1);

namespace Runalyze\Tests\Parameter\Application;

use Runalyze\Parameter\Application\EnergyUnit;
use Runalyze\Tests\Fake\FakeTranslator;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class EnergyUnitTest extends \PHPUnit\Framework\TestCase
{
    public function testDefaultsToKilocalories(): void
    {
        $unit = new EnergyUnit(EnergyUnit::KCAL, new FakeTranslator());

        $this->assertTrue($unit->isKCAL());
        $this->assertFalse($unit->isKJ());
        $this->assertSame(EnergyUnit::KCAL, $unit->unit());
        $this->assertEqualsWithDelta(1.0, $unit->factorFromKcalToUnit(), PHP_FLOAT_EPSILON);
    }

    public function testKilojoules(): void
    {
        $unit = new EnergyUnit(EnergyUnit::KJ, new FakeTranslator());

        $this->assertFalse($unit->isKCAL());
        $this->assertTrue($unit->isKJ());
        $this->assertSame(EnergyUnit::KJ, $unit->unit());
        $this->assertEqualsWithDelta(4.1868, $unit->factorFromKcalToUnit(), PHP_FLOAT_EPSILON);
    }

    public function testOptions(): void
    {
        $unit = new EnergyUnit(EnergyUnit::KCAL, new FakeTranslator());

        $this->assertSame([
            EnergyUnit::KCAL => 'Kilocalories',
            EnergyUnit::KJ => 'Kilojoules',
        ], $unit->options());
    }
}
