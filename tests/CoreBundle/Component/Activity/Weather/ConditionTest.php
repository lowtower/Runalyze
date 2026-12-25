<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Weather;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\Condition;
use Runalyze\Profile\Weather\WeatherConditionProfile;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class ConditionTest extends TestCase
{
    private Condition $object;

    protected function setUp(): void
    {
        $this->object = new Condition(0, new FakeTranslator());
    }

    public function testConditions(): void
    {
        foreach (Condition::completeList() as $id) {
            $this->object->set($id);

            $this->assertEquals($id, $this->object->id());
            $this->assertMatchesRegularExpression('/^<i class="weather(?: |")/', $this->object->icon());
            $this->assertNotEmpty($this->object->string());
        }
    }

    public function testUnknown(): void
    {
        $this->object->set(WeatherConditionProfile::UNKNOWN);

        $this->assertTrue($this->object->isUnknown());
        $this->assertSame('<i class="weather"></i>', $this->object->icon());
    }

    /**
     * @return iterable<string, array{int, string, string}>
     */
    public static function provideIcons(): iterable
    {
        yield 'sunny' => [WeatherConditionProfile::SUNNY, '<i class="weather weather-sun"></i>', '<i class="weather weather-moon"></i>'];
        yield 'cloudy' => [WeatherConditionProfile::CLOUDY, '<i class="weather weather-cloudy"></i>', '<i class="weather weather-cloudy"><i class="weather-night"></i></i>'];
        yield 'changeable' => [
            WeatherConditionProfile::CHANGEABLE,
            '<i class="weather weather-basecloud"><i class="weather-drizzle weather-sunny"></i></i>',
            '<i class="weather weather-basecloud"><i class="weather-drizzle weather-night"></i></i>',
        ];
        yield 'rainy' => [
            WeatherConditionProfile::RAINY,
            '<i class="weather weather-basecloud"><i class="weather-drizzle"></i></i>',
            '<i class="weather weather-basecloud"><i class="weather-drizzle weather-night"></i></i>',
        ];
        yield 'foggy' => [WeatherConditionProfile::FOGGY, '<i class="weather"><i class="weather-mist"></i></i>', '<i class="weather"><i class="weather-mist"></i></i>'];
    }

    #[DataProvider('provideIcons')]
    public function testIconDependsOnTheTimeOfDay(int $condition, string $day, string $night): void
    {
        $this->object->set($condition);

        $this->assertSame($day, $this->object->icon());
        $this->assertSame($night, $this->object->icon(true));
    }

    public function testIconWithTooltip(): void
    {
        $this->object->set(WeatherConditionProfile::SUNNY);

        $this->assertSame('<i class="weather weather-sun" rel="tooltip" title="20 °C"></i>', $this->object->icon(tooltip: '20 °C'));
    }

    public function testWrongId(): void
    {
        $this->object->set('foobar');
        $this->assertTrue($this->object->isUnknown());
    }
}
