<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Value;

use Iterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Elevation;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Tests\Fake\LegacyStateFixture;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class ElevationTest extends TestCase
{
    public function testConstructor(): void
    {
        $this->assertEquals('100', new Elevation(new FakeTranslator(), 100, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC))->string(false));
        $this->assertEquals('328', new Elevation(new FakeTranslator(), 100, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::IMPERIAL))->string(false));
    }

    public function testDefaultUnitIsIndependentOfExplicitPreferences(): void
    {
        $translator = new FakeTranslator();

        $this->assertSame(DistanceUnitSystem::METER, new Elevation($translator, 100)->unit());
        $this->assertSame(DistanceUnitSystem::FEET, new Elevation($translator, 100, new DistanceUnitSystem($translator, DistanceUnitSystem::IMPERIAL))->unit());
        $this->assertSame(DistanceUnitSystem::METER, new Elevation($translator, 100)->unit());
    }

    public function testSettingInPreferredUnit(): void
    {
        $this->assertSame(100, new Elevation(new FakeTranslator(), 0, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC))->setInPreferredUnit(100)->meter());
        $this->assertSame(30, new Elevation(new FakeTranslator(), 0, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::IMPERIAL))->setInPreferredUnit(100)->meter());
    }

    public function testFromMeter(): void
    {
        $Elevation = new Elevation(new FakeTranslator(), 0.0, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC));
        $Elevation->set(100);

        $this->assertSame(100, $Elevation->meter());
        $this->assertSame(328, $Elevation->feet());
    }

    public function testFromFeet(): void
    {
        $Elevation = new Elevation(new FakeTranslator(), 0.0, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC));
        $Elevation->setFeet(100);

        $this->assertSame(30, $Elevation->meter());
        $this->assertSame(100, $Elevation->feet());
    }

    public function testStaticMethod(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $this->assertSame('123', Elevation::format(123, false));
            $this->assertSame('5.000&nbsp;m', Elevation::format(5000));
            $this->assertSame('0&nbsp;m', Elevation::format(null));
        });
    }

    #[DataProvider('provideRoundingCases')]
    public function testMeterRoundsInsteadOfTruncating(float $value, int $expectedMeter): void
    {
        $Elevation = new Elevation(new FakeTranslator(), 0.0, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC));
        $Elevation->set($value);

        $this->assertSame($expectedMeter, $Elevation->meter());
    }

    /**
     * @return Iterator<string, array{float, int}>
     */
    public static function provideRoundingCases(): Iterator
    {
        yield 'positive value rounds up' => [30.7, 31];
        yield 'negative value rounds away from zero' => [-30.7, -31];
        yield 'positive half rounds up' => [99.5, 100];
        yield 'negative half rounds away from zero' => [-99.5, -100];
        yield 'positive value rounds down to zero' => [0.4, 0];
        yield 'negative value rounds up to zero' => [-0.4, 0];
    }

    public function testSetAcceptsNumericStringAndCastsToFloat(): void
    {
        $Elevation = new Elevation(new FakeTranslator(), 0.0, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC));
        $Elevation->set('100');

        $this->assertEqualsWithDelta(100.0, $Elevation->value(), PHP_FLOAT_EPSILON);
        $this->assertSame(100, $Elevation->meter());
    }

    public function testValueReturnsRawUnroundedFloat(): void
    {
        $Elevation = new Elevation(new FakeTranslator(), 0.0, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC));
        $Elevation->set(30.7);

        $this->assertEqualsWithDelta(30.7, $Elevation->value(), PHP_FLOAT_EPSILON);
    }

    public function testUnitReturnsMeterForMetricSystem(): void
    {
        $Elevation = new Elevation(new FakeTranslator(), 100, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC));

        $this->assertSame(DistanceUnitSystem::METER, $Elevation->unit());
    }

    public function testUnitReturnsFeetForImperialSystem(): void
    {
        $Elevation = new Elevation(new FakeTranslator(), 100, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::IMPERIAL));

        $this->assertSame(DistanceUnitSystem::FEET, $Elevation->unit());
    }

    public function testValueInPreferredUnitReturnsMeterForMetricSystem(): void
    {
        $Elevation = new Elevation(new FakeTranslator(), 100, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC));

        $this->assertSame(100, $Elevation->valueInPreferredUnit());
    }

    public function testValueInPreferredUnitReturnsFeetForImperialSystem(): void
    {
        $Elevation = new Elevation(new FakeTranslator(), 100, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::IMPERIAL));

        $this->assertSame(328, $Elevation->valueInPreferredUnit());
    }

    public function testStringMeterFormatsWithThousandsSeparatorAndUnit(): void
    {
        $Elevation = new Elevation(new FakeTranslator(), 5000, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC));

        $this->assertSame('5.000&nbsp;m', $Elevation->stringMeter());
    }

    public function testStringFeetFormatsWithThousandsSeparatorAndUnit(): void
    {
        $Elevation = new Elevation(new FakeTranslator(), 1524, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::IMPERIAL));

        $this->assertSame('5.000&nbsp;ft', $Elevation->stringFeet());
    }

    public function testStaticFormattingInPreferredUnitsWithoutRegistry(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $translator = new FakeTranslator();
            $imperial = new DistanceUnitSystem($translator, DistanceUnitSystem::IMPERIAL);
            $metric = new DistanceUnitSystem($translator, DistanceUnitSystem::METRIC);

            $this->assertSame('31&nbsp;m', Elevation::format(30.7, unitSystem: $metric));
            $this->assertSame('101&nbsp;ft', Elevation::format(30.7, unitSystem: $imperial));
            $this->assertSame('-101', Elevation::format(-30.7, false, $imperial));
            $this->assertSame('5.000&nbsp;ft', Elevation::format(1524, unitSystem: $imperial));
            $this->assertSame('0&nbsp;ft', Elevation::format(null, unitSystem: $imperial));
            $this->assertSame(new Elevation($translator, 30.7, $imperial)->string(), Elevation::format(30.7, unitSystem: $imperial));
        });
    }

    public function testLabelAndDefaultUnitWithoutRegistry(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $translator = $this->createStub(TranslatorInterface::class);
            $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);

            $elevation = new Elevation($translator);

            $this->assertSame('translated: Elevation', $elevation->label());
            $this->assertSame(DistanceUnitSystem::METER, $elevation->unit());
        });
    }
}
