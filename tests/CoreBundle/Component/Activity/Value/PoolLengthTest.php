<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Value;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\PoolLength;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Tests\Fake\LegacyStateFixture;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class PoolLengthTest extends TestCase
{
    public function testStaticFunction(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $this->assertSame('25&nbsp;' . DistanceUnitSystem::METER, PoolLength::format(2500, true));
            $this->assertSame('25', PoolLength::format(2500, false));
            $this->assertSame('26', PoolLength::format(2550, false));
            $this->assertSame('1,500', PoolLength::format(150000, false));
        });
    }

    public function testInMeter(): void
    {
        $PoolLength = new PoolLength(new FakeTranslator());
        $PoolLength->setMeter(50);

        $this->assertEquals(50, $PoolLength->meter());
        $this->assertSame('50&nbsp;' . DistanceUnitSystem::METER, $PoolLength->stringMeter());
    }

    public function testInCentimeter(): void
    {
        $PoolLength = new PoolLength(new FakeTranslator());
        $PoolLength->set(5000);

        $this->assertSame(5000, $PoolLength->cm());
        $this->assertSame('5000&nbsp;' . DistanceUnitSystem::CM, $PoolLength->stringCM());
    }

    public function testInYards(): void
    {
        $PoolLength = new PoolLength(new FakeTranslator());
        $PoolLength->setYards(27.34);

        $this->assertEqualsWithDelta(27.34, $PoolLength->yards(), PHP_FLOAT_EPSILON);
        $this->assertSame('27.34&nbsp;' . DistanceUnitSystem::YARDS, $PoolLength->stringYards());
    }

    public function testSettingInPreferredUnit(): void
    {
        $this->assertEquals(25, new PoolLength(new FakeTranslator(), 0, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC))->setInPreferredUnit(25)->meter());
        $this->assertEqualsWithDelta(54.68, new PoolLength(new FakeTranslator(), 0, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::IMPERIAL))->setInPreferredUnit(54.68)->yards(), PHP_FLOAT_EPSILON);
    }

    public function testSetRoundsInsteadOfTruncatingWhenDerivedFromYards(): void
    {
        $PoolLength = new PoolLength(new FakeTranslator());
        $PoolLength->setYards(27.34);

        $this->assertSame(2500, $PoolLength->cm());
    }

    public function testSetAcceptsNumericString(): void
    {
        $PoolLength = new PoolLength(new FakeTranslator());
        $PoolLength->set('2500');

        $this->assertSame(2500, $PoolLength->cm());
        $this->assertEqualsWithDelta(2500.0, $PoolLength->value(), PHP_FLOAT_EPSILON);
    }

    public function testValueIsRawUnroundedFloat(): void
    {
        $PoolLength = new PoolLength(new FakeTranslator());
        $PoolLength->set(2500.4);

        $this->assertEqualsWithDelta(2500.4, $PoolLength->value(), PHP_FLOAT_EPSILON);
        $this->assertSame(2500, $PoolLength->cm());
    }

    public function testCentimeterIsAliasForCm(): void
    {
        $PoolLength = new PoolLength(new FakeTranslator(), 2500);

        $this->assertSame($PoolLength->cm(), $PoolLength->centimeter());
    }

    public function testUnitReturnsMeterForMetricSystem(): void
    {
        $PoolLength = new PoolLength(new FakeTranslator(), 2500, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC));

        $this->assertSame(DistanceUnitSystem::METER, $PoolLength->unit());
    }

    public function testUnitReturnsYardsForImperialSystem(): void
    {
        $PoolLength = new PoolLength(new FakeTranslator(), 2500, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::IMPERIAL));

        $this->assertSame(DistanceUnitSystem::YARDS, $PoolLength->unit());
    }

    public function testValueInPreferredUnitReturnsMeterForMetricSystem(): void
    {
        $PoolLength = new PoolLength(new FakeTranslator(), 2500, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC));

        $this->assertEqualsWithDelta(25.0, $PoolLength->valueInPreferredUnit(), PHP_FLOAT_EPSILON);
    }

    public function testValueInPreferredUnitReturnsYardsForImperialSystem(): void
    {
        $PoolLength = new PoolLength(new FakeTranslator(), 2500, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::IMPERIAL));

        $this->assertEqualsWithDelta(27.34, $PoolLength->valueInPreferredUnit(), PHP_FLOAT_EPSILON);
    }

    public function testStringReturnsMeterFormatForMetricSystem(): void
    {
        $PoolLength = new PoolLength(new FakeTranslator(), 2500, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC));

        $this->assertSame($PoolLength->stringMeter(), $PoolLength->string());
    }

    public function testStringReturnsYardsFormatForImperialSystem(): void
    {
        $PoolLength = new PoolLength(new FakeTranslator(), 2500, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::IMPERIAL));

        $this->assertSame($PoolLength->stringYards(), $PoolLength->string());
    }

    public function testLabelAndDefaultUnitWithoutRegistry(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $translator = $this->createStub(TranslatorInterface::class);
            $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);

            $value = new PoolLength($translator);

            $this->assertSame('translated: Pool length', $value->label());
            $this->assertSame(DistanceUnitSystem::METER, $value->unit());
        });
    }
}
