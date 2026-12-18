<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration\Parameter;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class DistanceUnitSystemTest extends TestCase
{
    public function testDefaultConstructorResultsInMetric(): void
    {
        $UnitSystem = new DistanceUnitSystem(new FakeTranslator());

        $this->assertTrue($UnitSystem->isMetric());
        $this->assertFalse($UnitSystem->isImperial());
    }

    public function testConstructingWithImperialResultsInImperial(): void
    {
        $UnitSystem = new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::IMPERIAL);

        $this->assertTrue($UnitSystem->isImperial());
        $this->assertFalse($UnitSystem->isMetric());
    }

    public function testConstructingWithInvalidValueBypassesValidation(): void
    {
        $UnitSystem = new DistanceUnitSystem(new FakeTranslator(), 'not-a-valid-system');

        $this->assertFalse($UnitSystem->isMetric());
        $this->assertFalse($UnitSystem->isImperial());
        $this->assertSame('not-a-valid-system', $UnitSystem->value());
    }

    public function testSetFallsBackToConstructorDefaultForInvalidValue(): void
    {
        $UnitSystem = new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC);

        $UnitSystem->set(DistanceUnitSystem::IMPERIAL);
        $this->assertTrue($UnitSystem->isImperial());

        $UnitSystem->set('not-a-valid-system');

        $this->assertTrue($UnitSystem->isMetric());
    }

    public function testSetAcceptsValidValue(): void
    {
        $UnitSystem = new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC);

        $UnitSystem->set(DistanceUnitSystem::IMPERIAL);

        $this->assertTrue($UnitSystem->isImperial());
    }

    public function testDistanceToKmFactorIsOneForMetric(): void
    {
        $UnitSystem = new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC);

        $this->assertEqualsWithDelta(1.0, $UnitSystem->distanceToKmFactor(), PHP_FLOAT_EPSILON);
    }

    public function testDistanceToKmFactorIsInverseMileMultiplierForImperial(): void
    {
        $UnitSystem = new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::IMPERIAL);

        $this->assertSame(1 / DistanceUnitSystem::MILE_MULTIPLIER, $UnitSystem->distanceToKmFactor());
    }

    public function testDistanceToPreferredUnitFactorIsOneForMetric(): void
    {
        $UnitSystem = new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC);

        $this->assertEqualsWithDelta(1.0, $UnitSystem->distanceToPreferredUnitFactor(), PHP_FLOAT_EPSILON);
    }

    public function testDistanceToPreferredUnitFactorIsMileMultiplierForImperial(): void
    {
        $UnitSystem = new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::IMPERIAL);

        $this->assertSame(DistanceUnitSystem::MILE_MULTIPLIER, $UnitSystem->distanceToPreferredUnitFactor());
    }

    public function testDistanceUnitReturnsKmForMetric(): void
    {
        $UnitSystem = new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC);

        $this->assertSame(DistanceUnitSystem::KM, $UnitSystem->distanceUnit());
    }

    public function testDistanceUnitReturnsMilesForImperial(): void
    {
        $UnitSystem = new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::IMPERIAL);

        $this->assertSame(DistanceUnitSystem::MILES, $UnitSystem->distanceUnit());
    }

    public function testOptionsUseInjectedTranslator(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);

        $parameter = new DistanceUnitSystem($translator);

        $this->assertSame([
            DistanceUnitSystem::METRIC => 'translated: Metric units',
            DistanceUnitSystem::IMPERIAL => 'translated: Imperial units',
        ], $parameter->options());
    }

    public function testElevationAndStrideLengthUseMetersOrFeet(): void
    {
        $system = new DistanceUnitSystem(new FakeTranslator());

        $this->assertSame(DistanceUnitSystem::METER, $system->elevationUnit());
        $this->assertSame(DistanceUnitSystem::METER, $system->strideLengthUnit());

        $system->set(DistanceUnitSystem::IMPERIAL);

        $this->assertSame(DistanceUnitSystem::FEET, $system->elevationUnit());
        $this->assertSame(DistanceUnitSystem::FEET, $system->strideLengthUnit());
    }
}
