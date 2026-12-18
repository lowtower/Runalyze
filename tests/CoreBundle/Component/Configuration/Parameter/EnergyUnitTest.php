<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration\Parameter;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\EnergyUnit;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class EnergyUnitTest extends TestCase
{
    public function testDefaultsToKilocalories(): void
    {
        $unit = new EnergyUnit(new FakeTranslator());

        $this->assertTrue($unit->isKCAL());
        $this->assertFalse($unit->isKJ());
        $this->assertSame(EnergyUnit::KCAL, $unit->unit());
        $this->assertEqualsWithDelta(1.0, $unit->factorFromKcalToUnit(), PHP_FLOAT_EPSILON);
    }

    public function testKilojoules(): void
    {
        $unit = new EnergyUnit(new FakeTranslator(), EnergyUnit::KJ);

        $this->assertFalse($unit->isKCAL());
        $this->assertTrue($unit->isKJ());
        $this->assertSame(EnergyUnit::KJ, $unit->unit());
        $this->assertEqualsWithDelta(4.1868, $unit->factorFromKcalToUnit(), PHP_FLOAT_EPSILON);
    }

    public function testOptions(): void
    {
        $unit = new EnergyUnit(new FakeTranslator(), EnergyUnit::KCAL);

        $this->assertSame([
            EnergyUnit::KCAL => 'Kilocalories',
            EnergyUnit::KJ => 'Kilojoules',
        ], $unit->options());
    }

    public function testOptionsUseInjectedTranslator(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);

        $parameter = new EnergyUnit($translator);

        $this->assertSame([
            EnergyUnit::KCAL => 'translated: Kilocalories',
            EnergyUnit::KJ => 'translated: Kilojoules',
        ], $parameter->options());
    }
}
