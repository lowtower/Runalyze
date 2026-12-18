<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Value;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Energy;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\EnergyUnit;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Tests\Fake\LegacyStateFixture;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class EnergyTest extends TestCase
{
    public function testConstructor(): void
    {
        $this->assertEquals('100', new Energy(new FakeTranslator(), 100, new EnergyUnit(new FakeTranslator(), EnergyUnit::KCAL))->string(false));
        $this->assertEquals('419', new Energy(new FakeTranslator(), 100, new EnergyUnit(new FakeTranslator(), EnergyUnit::KJ))->string(false));
    }

    public function testDefaultUnitIsIndependentOfExplicitPreferences(): void
    {
        $translator = new FakeTranslator();

        $this->assertSame(EnergyUnit::KCAL, new Energy($translator, 100)->unit());
        $this->assertSame(EnergyUnit::KJ, new Energy($translator, 100, new EnergyUnit($translator, EnergyUnit::KJ))->unit());
        $this->assertSame(EnergyUnit::KCAL, new Energy($translator, 100)->unit());
    }

    public function testSettingInPreferredUnit(): void
    {
        $this->assertSame(100, new Energy(new FakeTranslator(), 0, new EnergyUnit(new FakeTranslator(), EnergyUnit::KCAL))->setInPreferredUnit(100)->kcal());
        $this->assertSame(24, new Energy(new FakeTranslator(), 0, new EnergyUnit(new FakeTranslator(), EnergyUnit::KJ))->setInPreferredUnit(100)->kcal());
    }

    public function testFromKilocalorie(): void
    {
        $Energy = new Energy(new FakeTranslator(), 0, new EnergyUnit(new FakeTranslator(), EnergyUnit::KCAL));
        $Energy->set(100);

        $this->assertSame(100, $Energy->kcal());
        $this->assertSame(419, $Energy->kj());
    }

    public function testFromKilojule(): void
    {
        $Energy = new Energy(new FakeTranslator(), 0, new EnergyUnit(new FakeTranslator(), EnergyUnit::KCAL));
        $Energy->setKJ(41868);

        $this->assertSame(10000, $Energy->kcal());
        $this->assertSame(41868, $Energy->kj());
    }

    public function testStaticMethod(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $this->assertSame('123', Energy::format(123, false));
            $this->assertSame('101&nbsp;kcal', Energy::format(100.9));
            $this->assertSame('150000', Energy::format(150000, false));
        });
    }

    public function testSetAcceptsNumericString(): void
    {
        $Energy = new Energy(new FakeTranslator(), 0, new EnergyUnit(new FakeTranslator(), EnergyUnit::KCAL));
        $Energy->set('100');

        $this->assertSame(100, $Energy->kcal());
    }

    public function testValueIsAliasForKcal(): void
    {
        $Energy = new Energy(new FakeTranslator(), 150, new EnergyUnit(new FakeTranslator(), EnergyUnit::KCAL));

        $this->assertSame($Energy->kcal(), $Energy->value());
    }

    public function testValueInPreferredUnitReturnsKcalForKcalPreference(): void
    {
        $Energy = new Energy(new FakeTranslator(), 100, new EnergyUnit(new FakeTranslator(), EnergyUnit::KCAL));

        $this->assertSame(100, $Energy->valueInPreferredUnit());
    }

    public function testValueInPreferredUnitReturnsKjForKjPreference(): void
    {
        $Energy = new Energy(new FakeTranslator(), 100, new EnergyUnit(new FakeTranslator(), EnergyUnit::KJ));

        $this->assertSame(419, $Energy->valueInPreferredUnit());
    }

    public function testStringKcalWithUnit(): void
    {
        $Energy = new Energy(new FakeTranslator(), 100, new EnergyUnit(new FakeTranslator(), EnergyUnit::KCAL));

        $this->assertSame('100&nbsp;kcal', $Energy->stringKcal());
    }

    public function testStringKJWithUnit(): void
    {
        $Energy = new Energy(new FakeTranslator(), 100, new EnergyUnit(new FakeTranslator(), EnergyUnit::KCAL));

        $this->assertSame('419&nbsp;kJ', $Energy->stringKJ());
    }

    public function testStringKcalDoesNotGroupThousands(): void
    {
        $Energy = new Energy(new FakeTranslator(), 150000, new EnergyUnit(new FakeTranslator(), EnergyUnit::KCAL));

        $this->assertSame('150000', $Energy->stringKcal(false));
    }

    public function testSetRoundsFractionalKcalInsteadOfTruncating(): void
    {
        $Energy = new Energy(new FakeTranslator(), 0, new EnergyUnit(new FakeTranslator(), EnergyUnit::KCAL));
        $Energy->set(100.9);

        $this->assertSame(101, $Energy->kcal());
    }

    public function testSetKJRoundsInsteadOfTruncating(): void
    {
        $Energy = new Energy(new FakeTranslator(), 0, new EnergyUnit(new FakeTranslator(), EnergyUnit::KCAL));
        $Energy->setKJ(100);

        $this->assertSame(24, $Energy->kcal());
    }

    public function testLabelAndDefaultUnitWithoutRegistry(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $translator = $this->createStub(TranslatorInterface::class);
            $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);

            $value = new Energy($translator);

            $this->assertSame('translated: Energy', $value->label());
            $this->assertSame(EnergyUnit::KCAL, $value->unit());
        });
    }

    public function testNullEnergyIsRepresentedAsZero(): void
    {
        $energy = new Energy(new FakeTranslator(), null);

        $this->assertSame(0, $energy->value());
        $this->assertSame('0&nbsp;kcal', $energy->string());
    }
}
