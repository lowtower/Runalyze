<?php

declare(strict_types=1);

namespace Runalyze\Activity;

use Runalyze\Configuration;
use Runalyze\Parameter\Application\EnergyUnit;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Tests\Fake\LegacyStateFixture;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class EnergyTest extends \PHPUnit\Framework\TestCase
{
    public function testConstructor(): void
    {
        $this->assertEquals('100', new Energy(100, new EnergyUnit(EnergyUnit::KCAL, new FakeTranslator()), new FakeTranslator())->string(false));
        $this->assertEquals('419', new Energy(100, new EnergyUnit(EnergyUnit::KJ, new FakeTranslator()), new FakeTranslator())->string(false));
    }

    public function testDefaultUnitIsIndependentOfGlobalConfigurationAndExplicitPreferences(): void
    {
        $translator = new FakeTranslator();
        new LegacyStateFixture()->run(function () use ($translator): void {
            Configuration::General($translator)->energyUnit()->set(EnergyUnit::KJ);

            $this->assertSame(EnergyUnit::KCAL, new Energy(100, translator: $translator)->unit());
            $this->assertSame(EnergyUnit::KJ, new Energy(100, new EnergyUnit(EnergyUnit::KJ, $translator), $translator)->unit());
            $this->assertSame(EnergyUnit::KCAL, new Energy(100, translator: $translator)->unit());
        }, $translator);
    }

    public function testSettingInPreferredUnit(): void
    {
        $this->assertSame(100, new Energy(0, new EnergyUnit(EnergyUnit::KCAL, new FakeTranslator()), new FakeTranslator())->setInPreferredUnit(100)->kcal());
        $this->assertSame(24, new Energy(0, new EnergyUnit(EnergyUnit::KJ, new FakeTranslator()), new FakeTranslator())->setInPreferredUnit(100)->kcal());
    }

    public function testFromKilocalorie(): void
    {
        $Energy = new Energy(0, new EnergyUnit(EnergyUnit::KCAL, new FakeTranslator()), new FakeTranslator());
        $Energy->set(100);

        $this->assertSame(100, $Energy->kcal());
        $this->assertSame(419, $Energy->kj());
    }

    public function testFromKilojule(): void
    {
        $Energy = new Energy(0, new EnergyUnit(EnergyUnit::KCAL, new FakeTranslator()), new FakeTranslator());
        $Energy->setKJ(41868);

        $this->assertSame(10000, $Energy->kcal());
        $this->assertSame(41868, $Energy->kj());
    }

    public function testStaticMethod(): void
    {
        $translator = new FakeTranslator();
        new LegacyStateFixture()->run(function () use ($translator): void {
            Configuration::General($translator)->energyUnit()->set(EnergyUnit::KJ);

            $this->assertEquals('123', Energy::format(123, false));
        }, $translator);
    }

    public function testSetAcceptsNumericString(): void
    {
        $Energy = new Energy(0, new EnergyUnit(EnergyUnit::KCAL, new FakeTranslator()), new FakeTranslator());
        $Energy->set('100');

        $this->assertSame(100, $Energy->kcal());
    }

    public function testValueIsAliasForKcal(): void
    {
        $Energy = new Energy(150, new EnergyUnit(EnergyUnit::KCAL, new FakeTranslator()), new FakeTranslator());

        $this->assertSame($Energy->kcal(), $Energy->value());
    }

    public function testValueInPreferredUnitReturnsKcalForKcalPreference(): void
    {
        $Energy = new Energy(100, new EnergyUnit(EnergyUnit::KCAL, new FakeTranslator()), new FakeTranslator());

        $this->assertSame(100, $Energy->valueInPreferredUnit());
    }

    public function testValueInPreferredUnitReturnsKjForKjPreference(): void
    {
        $Energy = new Energy(100, new EnergyUnit(EnergyUnit::KJ, new FakeTranslator()), new FakeTranslator());

        $this->assertSame(419, $Energy->valueInPreferredUnit());
    }

    public function testStringKcalWithUnit(): void
    {
        $Energy = new Energy(100, new EnergyUnit(EnergyUnit::KCAL, new FakeTranslator()), new FakeTranslator());

        $this->assertSame('100&nbsp;kcal', $Energy->stringKcal());
    }

    public function testStringKJWithUnit(): void
    {
        $Energy = new Energy(100, new EnergyUnit(EnergyUnit::KCAL, new FakeTranslator()), new FakeTranslator());

        $this->assertSame('419&nbsp;kJ', $Energy->stringKJ());
    }

    public function testStringKcalDoesNotGroupThousands(): void
    {
        $Energy = new Energy(150000, new EnergyUnit(EnergyUnit::KCAL, new FakeTranslator()), new FakeTranslator());

        $this->assertSame('150000', $Energy->stringKcal(false));
    }

    public function testSetRoundsFractionalKcalInsteadOfTruncating(): void
    {
        $Energy = new Energy(0, new EnergyUnit(EnergyUnit::KCAL, new FakeTranslator()), new FakeTranslator());
        $Energy->set(100.9);

        $this->assertSame(101, $Energy->kcal());
    }

    public function testSetKJRoundsInsteadOfTruncating(): void
    {
        $Energy = new Energy(0, new EnergyUnit(EnergyUnit::KCAL, new FakeTranslator()), new FakeTranslator());
        $Energy->setKJ(100);

        $this->assertSame(24, $Energy->kcal());
    }
}
