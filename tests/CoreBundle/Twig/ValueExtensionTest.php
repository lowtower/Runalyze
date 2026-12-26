<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Twig;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\Stub;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\WeightUnit as WeightUnitParameter;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Unit\DistanceUnit;
use Runalyze\Bundle\CoreBundle\Component\Unit\EnergyUnit;
use Runalyze\Bundle\CoreBundle\Component\Unit\HeartRateUnit;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Runalyze\Bundle\CoreBundle\Component\Unit\TemperatureUnit;
use Runalyze\Bundle\CoreBundle\Component\Unit\WeightUnit;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Twig\ValueExtension;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class ValueExtensionTest extends \PHPUnit\Framework\TestCase
{
    protected ValueExtension $Extension;

    protected function setUp(): void
    {
        $this->Extension = $this->getExtensionFor();
    }

    /**
     * @param array<string, mixed> $configurationListData
     */
    protected function getExtensionFor(array $configurationListData = []): ValueExtension
    {
        /** @var ConfigurationManager&Stub $configManager */
        $configManager = $this->createStub(ConfigurationManager::class);
        $configManager
            ->method('getList')
            ->willReturn(new RunalyzeConfigurationList(new FakeTranslator(), $configurationListData));

        return new ValueExtension($configManager);
    }

    public function testSimpleValue(): void
    {
        $value = $this->Extension->value(3.14159, 'pi', 2, ',');

        $this->assertSame('3,14', $value->getValue());
        $this->assertSame('pi', $value->getUnit());
    }

    public function testDistanceWithGivenUnit(): void
    {
        $this->assertSame('3.14&nbsp;km', $this->Extension->distance(3.14, DistanceUnit::Kilometer)->getWithUnit());
        $this->assertSame('1.00&nbsp;mi', $this->Extension->distance(1.609, DistanceUnit::Miles)->getWithUnit());
    }

    public function testElevationWithGivenUnit(): void
    {
        $this->assertSame('247&nbsp;m', $this->Extension->elevation(247, DistanceUnit::Meter)->getWithUnit());
    }

    public function testStrideLengthWithGivenUnit(): void
    {
        $this->assertSame('1.23&nbsp;m', $this->Extension->strideLength(123, DistanceUnit::Meter)->getWithUnit());
    }

    public function testEnergyWithGivenUnit(): void
    {
        $this->assertSame('512&nbsp;kcal', $this->Extension->energy(512, EnergyUnit::Kilocalories)->getWithUnit());
    }

    public function testHeartRateWithGivenUnit(): void
    {
        $this->assertSame('120&nbsp;bpm', $this->Extension->heartRate(120, HeartRateUnit::beatsPerMinute())->getWithUnit());
        $this->assertSame('84&nbsp;%', $this->Extension->heartRate(168, HeartRateUnit::percentMaximum(200))->getWithUnit());
        $this->assertSame('67&nbsp;%', $this->Extension->heartRate(140, HeartRateUnit::percentReserve(180, 60))->getWithUnit());
    }

    public function testHeartRateComparisonWithGivenUnit(): void
    {
        $this->assertSame('10&nbsp;bpm', $this->Extension->heartRateComparison(130, 120, HeartRateUnit::beatsPerMinute())->getWithUnit());
        $this->assertSame('-7&nbsp;bpm', $this->Extension->heartRateComparison(113, 120, HeartRateUnit::beatsPerMinute())->getWithUnit());
        $this->assertSame('2&nbsp;%', $this->Extension->heartRateComparison(172, 168, HeartRateUnit::percentMaximum(200))->getWithUnit());
        $this->assertSame('-15&nbsp;%', $this->Extension->heartRateComparison(122, 140, HeartRateUnit::percentReserve(180, 60))->getWithUnit());
    }

    public function testPaceWithGivenUnit(): void
    {
        $this->assertSame('5:30/km', $this->Extension->pace(330, PaceUnit::SecondsPerKilometer)->getWithUnit());
        $this->assertSame('10.9&nbsp;km/h', $this->Extension->pace(330, PaceUnit::KilometerPerHour)->getWithUnit());
    }

    public function testPaceComparisonWithGivenUnit(): void
    {
        $this->assertSame('-0:30/km', $this->Extension->paceComparison(300, 330, PaceUnit::SecondsPerKilometer)->getWithUnit());
        $this->assertSame('0.9&nbsp;km/h', $this->Extension->paceComparison(330, 360, PaceUnit::KilometerPerHour)->getWithUnit());
        $this->assertSame('0.0&nbsp;km/h', $this->Extension->paceComparison(330, 330, PaceUnit::KilometerPerHour)->getWithUnit());
    }

    public function testTemperatureWithGivenUnit(): void
    {
        $this->assertSame('13&nbsp;°C', $this->Extension->temperature(13, TemperatureUnit::Celsius)->getWithUnit());
    }

    public function testWeightWithGivenUnit(): void
    {
        $this->assertSame('87.3&nbsp;kg', $this->Extension->weight(87.332, WeightUnit::Kilogram)->getWithUnit());
        $this->assertSame('165.3&nbsp;lbs', $this->Extension->weight(75, WeightUnit::Pounds)->getWithUnit());
        $this->assertSame('11.8&nbsp;st', $this->Extension->weight(75, WeightUnit::Stones)->getWithUnit());
    }

    public function testWeightUsesConfiguredUnitWithoutChangingOtherInstances(): void
    {
        $pounds = $this->getExtensionFor([
            'general.WEIGHT_UNIT' => WeightUnitParameter::POUNDS,
        ]);
        $stones = $this->getExtensionFor([
            'general.WEIGHT_UNIT' => WeightUnitParameter::STONES,
        ]);

        $this->assertSame('75.0&nbsp;kg', $this->Extension->weight(75)->getWithUnit());
        $this->assertSame('165.3&nbsp;lbs', $pounds->weight(75)->getWithUnit());
        $this->assertSame('11.8&nbsp;st', $stones->weight(75)->getWithUnit());
        $this->assertSame('75.0&nbsp;kg', $this->Extension->weight(75)->getWithUnit());
    }

    public function testWeightUsesExplicitPrecisionWithoutChangingTheDefault(): void
    {
        $value = $this->Extension->weight(12.3456, WeightUnit::Kilogram, 3);

        $this->assertSame('12.346&nbsp;kg', $value->getWithUnit());
        $this->assertSame('12.3', $value->getValue(1));
        $this->assertSame('12.3&nbsp;kg', $this->Extension->weight(12.3456)->getWithUnit());
    }

    public function testChartUnitReturnsDeclarativeConversion(): void
    {
        $this->assertSame([
            'kind' => 'number',
            'unit' => 'km/h',
            'decimals' => 1,
            'conversion' => 'dividend',
            'multiplier' => 3600.0,
        ], $this->Extension->chartUnit(PaceUnit::KilometerPerHour));
    }
}
