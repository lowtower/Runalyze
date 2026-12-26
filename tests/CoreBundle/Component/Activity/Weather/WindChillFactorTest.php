<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Weather;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityDataview;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Temperature as ActivityTemperature;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WindChillFactor;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WindSpeed;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\TemperatureUnit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class WindChillFactorTest extends TestCase
{
    public function testUnknownInputData(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new WindChillFactor(new FakeTranslator(), new WindSpeed(new FakeTranslator(), 20), new ActivityTemperature(new FakeTranslator()));
    }

    public function testSimpleExample(): void
    {
        $WindChill = new WindChillFactor(new FakeTranslator(), new WindSpeed(new FakeTranslator(), 20), new ActivityTemperature(new FakeTranslator(), 10), 3.6);

        $this->assertEqualsWithDelta(7.1, $WindChill->value(), 0.1);
    }

    #[DataProvider('activitySpeeds')]
    public function testActivityWindChillUsesTheRoundedSpeed(?float $distance, float $windSpeed, float $expectedTemperature): void
    {
        $translator = new FakeTranslator();
        $activity = new ActivityDetails([
            ActivityDetails::TIME_IN_SECONDS => 1014,
            ActivityDetails::DISTANCE => $distance,
            ActivityDetails::TEMPERATURE => -5.0,
            ActivityDetails::WINDSPEED => $windSpeed,
        ], $translator);

        $view = new ActivityDataview($activity, $translator, new AccountActivityViewSettings(new RunalyzeConfigurationList($translator)));

        $this->assertSame($expectedTemperature, $view->windChillFactor()->value());
    }

    /**
     * @return iterable<string, array{float|null, float, float}>
     */
    public static function activitySpeeds(): iterable
    {
        yield 'rounded speed reaches the threshold' => [1.0, 1.4, -7.26];
        yield 'combined speed remains below the threshold' => [1.0, 1.3, -5.0];
        yield 'unknown distance contributes zero speed' => [null, 1.4, -5.0];
    }

    public function testThatObjectIsCloned(): void
    {
        $Temperature = new ActivityTemperature(new FakeTranslator(), 37.16, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::FAHRENHEIT));
        $WindChill = new WindChillFactor(new FakeTranslator(), new WindSpeed(new FakeTranslator(), 0), $Temperature);

        $this->assertEquals($Temperature->valueInPreferredUnit(), $WindChill->adjustedTemperature()->valueInPreferredUnit());
        $this->assertSame($Temperature->string(true, 2), $WindChill->string(true, 2));
    }

    public function testLabelAndUnit(): void
    {
        $WindChill = new WindChillFactor(new FakeTranslator(), new WindSpeed(new FakeTranslator(), 20), new ActivityTemperature(new FakeTranslator(), 10));

        $this->assertSame('Wind chill factor', $WindChill->label());
        $this->assertSame(TemperatureUnit::CELSIUS, $WindChill->unit());
    }

    public function testValueInPreferredUnitUsesInitialUnit(): void
    {
        $Temperature = new ActivityTemperature(new FakeTranslator(), 10, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::FAHRENHEIT));
        $WindChill = new WindChillFactor(new FakeTranslator(), new WindSpeed(new FakeTranslator(), 20), $Temperature, 3.6);

        $this->assertEqualsWithDelta(44.708, $WindChill->valueInPreferredUnit(), 0.01);
    }

    public function testManualAdjustment(): void
    {
        $WindChill = new WindChillFactor(new FakeTranslator(), new WindSpeed(new FakeTranslator(), 20), new ActivityTemperature(new FakeTranslator(), 10));
        $WindChill->set(-2.5);

        $this->assertEqualsWithDelta(-2.5, $WindChill->value(), 0.001);
    }
}
