<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Value;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\StrideLength;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Tests\Fake\LegacyStateFixture;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class StrideLengthTest extends TestCase
{
    public function testStaticFunction(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $this->assertSame('1.23&nbsp;' . DistanceUnitSystem::METER, StrideLength::format(123, true));
            $this->assertSame('1.23', StrideLength::format(123, false));
            $this->assertSame('1,234.56', StrideLength::format(123456, false));
        });
    }

    public function testInMeter(): void
    {
        $StrideLength = new StrideLength(new FakeTranslator());
        $StrideLength->setMeter(1.07);

        $this->assertEqualsWithDelta(1.07, $StrideLength->meter(), PHP_FLOAT_EPSILON);
        $this->assertSame('1.07&nbsp;' . DistanceUnitSystem::METER, $StrideLength->stringMeter());
    }

    public function testInCentimeter(): void
    {
        $StrideLength = new StrideLength(new FakeTranslator());
        $StrideLength->set(87);

        $this->assertSame(87, $StrideLength->cm());
        $this->assertSame('87&nbsp;' . DistanceUnitSystem::CM, $StrideLength->stringCM());
    }

    public function testInFeet(): void
    {
        $StrideLength = new StrideLength(new FakeTranslator());
        $StrideLength->setFeet(3.2);

        $this->assertEqualsWithDelta(3.2, $StrideLength->feet(), PHP_FLOAT_EPSILON);
        $this->assertSame('3.2&nbsp;' . DistanceUnitSystem::FEET, $StrideLength->stringFeet());
    }

    public function testSettingInPreferredUnit(): void
    {
        $this->assertEqualsWithDelta(1.23, new StrideLength(new FakeTranslator(), 0, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC))->setInPreferredUnit(1.23)->meter(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(3.2, new StrideLength(new FakeTranslator(), 0, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::IMPERIAL))->setInPreferredUnit(3.2)->feet(), PHP_FLOAT_EPSILON);
    }

    public function testSetRoundsInsteadOfTruncatingWhenDerivedFromFeet(): void
    {
        $StrideLength = new StrideLength(new FakeTranslator());
        $StrideLength->setFeet(3.2);

        $this->assertSame(98, $StrideLength->cm());
    }

    public function testSetAcceptsNumericString(): void
    {
        $StrideLength = new StrideLength(new FakeTranslator());
        $StrideLength->set('87');

        $this->assertSame(87, $StrideLength->cm());
        $this->assertEqualsWithDelta(87.0, $StrideLength->value(), PHP_FLOAT_EPSILON);
    }

    public function testValueIsRawUnroundedFloat(): void
    {
        $StrideLength = new StrideLength(new FakeTranslator());
        $StrideLength->set(87.6);

        $this->assertEqualsWithDelta(87.6, $StrideLength->value(), PHP_FLOAT_EPSILON);
        $this->assertSame(88, $StrideLength->cm());
    }

    public function testCentimeterIsAliasForCm(): void
    {
        $StrideLength = new StrideLength(new FakeTranslator(), 123);

        $this->assertSame($StrideLength->cm(), $StrideLength->centimeter());
    }

    public function testUnitReturnsMeterForMetricSystem(): void
    {
        $StrideLength = new StrideLength(new FakeTranslator(), 123, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC));

        $this->assertSame(DistanceUnitSystem::METER, $StrideLength->unit());
    }

    public function testUnitReturnsFeetForImperialSystem(): void
    {
        $StrideLength = new StrideLength(new FakeTranslator(), 123, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::IMPERIAL));

        $this->assertSame(DistanceUnitSystem::FEET, $StrideLength->unit());
    }

    public function testValueInPreferredUnitReturnsMeterForMetricSystem(): void
    {
        $StrideLength = new StrideLength(new FakeTranslator(), 123, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC));

        $this->assertEqualsWithDelta(1.23, $StrideLength->valueInPreferredUnit(), PHP_FLOAT_EPSILON);
    }

    public function testValueInPreferredUnitReturnsFeetForImperialSystem(): void
    {
        $StrideLength = new StrideLength(new FakeTranslator(), 98, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::IMPERIAL));

        $this->assertEqualsWithDelta(3.22, $StrideLength->valueInPreferredUnit(), PHP_FLOAT_EPSILON);
    }

    public function testStringReturnsMeterFormatForMetricSystem(): void
    {
        $StrideLength = new StrideLength(new FakeTranslator(), 123, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC));

        $this->assertSame($StrideLength->stringMeter(), $StrideLength->string());
    }

    public function testStringReturnsFeetFormatForImperialSystem(): void
    {
        $StrideLength = new StrideLength(new FakeTranslator(), 98, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::IMPERIAL));

        $this->assertSame($StrideLength->stringFeet(), $StrideLength->string());
    }

    public function testLabelAndDefaultUnitWithoutRegistry(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $translator = $this->createStub(TranslatorInterface::class);
            $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);

            $value = new StrideLength($translator);

            $this->assertSame('translated: Stride length', $value->label());
            $this->assertSame(DistanceUnitSystem::METER, $value->unit());
        });
    }
}
