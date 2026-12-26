<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Entity;

use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherCondition;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherData;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherSource;
use Runalyze\Bundle\CoreBundle\Entity\Weathercache;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Location;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class WeathercacheTest extends TestCase
{
    private Weathercache $weathercache;

    protected function setUp(): void
    {
        $this->weathercache = new Weathercache();
    }

    public function testGeohashDefaultsToEmptyString(): void
    {
        $this->assertSame('', $this->weathercache->getGeohash());
    }

    public function testWeatheridDefaultsToOne(): void
    {
        $this->assertSame(1, $this->weathercache->getWeatherid());
    }

    public function testSetGeohashTruncatesToDatabasePrecision(): void
    {
        $this->weathercache->setGeohash('u33dc1v0xv1n');

        $this->assertSame('u33dc', $this->weathercache->getGeohash());
    }

    public function testSetTimeStoresValue(): void
    {
        $this->weathercache->setTime(1234567890);

        $this->assertSame(1234567890, $this->weathercache->getTime());
    }

    public function testScalarWeatherValuesAreStoredAndSettersAreFluent(): void
    {
        $this->assertSame($this->weathercache, $this->weathercache->setTemperature(10));
        $this->assertSame($this->weathercache, $this->weathercache->setWindSpeed(25));
        $this->assertSame($this->weathercache, $this->weathercache->setWindDeg(302));
        $this->assertSame($this->weathercache, $this->weathercache->setHumidity(86));
        $this->assertSame($this->weathercache, $this->weathercache->setPressure(1033));
        $this->assertSame($this->weathercache, $this->weathercache->setWeatherid(WeatherCondition::Cloudy->value));
        $this->assertSame($this->weathercache, $this->weathercache->setWeatherSource(WeatherSource::OpenWeatherMap->value));

        $this->assertSame(10, $this->weathercache->getTemperature());
        $this->assertSame(25, $this->weathercache->getWindSpeed());
        $this->assertSame(302, $this->weathercache->getWindDeg());
        $this->assertSame(86, $this->weathercache->getHumidity());
        $this->assertSame(1033, $this->weathercache->getPressure());
        $this->assertSame(WeatherCondition::Cloudy->value, $this->weathercache->getWeatherid());
        $this->assertSame(WeatherSource::OpenWeatherMap->value, $this->weathercache->getWeatherSource());
    }

    public function testNullableScalarWeatherValuesCanBeCleared(): void
    {
        $this->weathercache->setTemperature(10);
        $this->weathercache->setWindSpeed(25);
        $this->weathercache->setWindDeg(302);
        $this->weathercache->setHumidity(86);
        $this->weathercache->setPressure(1033);
        $this->weathercache->setWeatherSource(WeatherSource::OpenWeatherMap->value);

        $this->weathercache->setTemperature(null);
        $this->weathercache->setWindSpeed(null);
        $this->weathercache->setWindDeg(null);
        $this->weathercache->setHumidity(null);
        $this->weathercache->setPressure(null);
        $this->weathercache->setWeatherSource(null);

        $this->assertNull($this->weathercache->getTemperature());
        $this->assertNull($this->weathercache->getWindSpeed());
        $this->assertNull($this->weathercache->getWindDeg());
        $this->assertNull($this->weathercache->getHumidity());
        $this->assertNull($this->weathercache->getPressure());
        $this->assertNull($this->weathercache->getWeatherSource());
    }

    public function testGetAsWeatherDataMapsAllFields(): void
    {
        $this->weathercache->setWeatherid(WeatherCondition::Cloudy->value);
        $this->weathercache->setTemperature(10);
        $this->weathercache->setPressure(1033);
        $this->weathercache->setHumidity(86);
        $this->weathercache->setWindSpeed(25);
        $this->weathercache->setWindDeg(302);
        $this->weathercache->setWeatherSource(WeatherSource::OpenWeatherMap->value);

        $data = $this->weathercache->getAsWeatherData();

        $this->assertSame(WeatherCondition::Cloudy->value, $data->InternalConditionId);
        $this->assertSame(10, $data->Temperature);
        $this->assertSame(1033, $data->AirPressure);
        $this->assertSame(86, $data->Humidity);
        $this->assertSame(25, $data->WindSpeed);
        $this->assertSame(302, $data->WindDirection);
        $this->assertSame(WeatherSource::OpenWeatherMap->value, $data->Source);
    }

    public function testSetWeatherDataAppliesAllFields(): void
    {
        $data = new WeatherData();
        $data->InternalConditionId = WeatherCondition::Cloudy->value;
        $data->Temperature = 10;
        $data->AirPressure = 1033;
        $data->Humidity = 86;
        $data->WindSpeed = 25;
        $data->WindDirection = 302;
        $data->Source = WeatherSource::OpenWeatherMap->value;

        $this->weathercache->setWeatherData($data);

        $this->assertSame(WeatherCondition::Cloudy->value, $this->weathercache->getWeatherid());
        $this->assertSame(10, $this->weathercache->getTemperature());
        $this->assertSame(1033, $this->weathercache->getPressure());
        $this->assertSame(86, $this->weathercache->getHumidity());
        $this->assertSame(25, $this->weathercache->getWindSpeed());
        $this->assertSame(302, $this->weathercache->getWindDeg());
        $this->assertSame(WeatherSource::OpenWeatherMap->value, $this->weathercache->getWeatherSource());
    }

    public function testSetLocationStoresTruncatedGeohashAndTimestamp(): void
    {
        $location = new Location();
        $location->setPosition(52.52, 13.41);
        $location->setDateTime(new \DateTime()->setTimestamp(1234567890));

        $this->weathercache->setLocation($location);

        $this->assertSame(substr((string) $location->getGeohash(), 0, Weathercache::GEOHASH_PRECISION_DATABASE), $this->weathercache->getGeohash());
        $this->assertSame(1234567890, $this->weathercache->getTime());
    }

    public function testSetLocationThrowsWhenLocationHasNoPosition(): void
    {
        $location = new Location();
        $location->setDateTime(new \DateTime());

        $this->expectException(\InvalidArgumentException::class);

        $this->weathercache->setLocation($location);
    }

    public function testSetLocationThrowsWhenLocationHasNoDateTime(): void
    {
        $location = new Location();
        $location->setPosition(52.52, 13.41);

        $this->expectException(\InvalidArgumentException::class);

        $this->weathercache->setLocation($location);
    }

    public function testSetWeatherDataRoundsFractionalMeasurements(): void
    {
        $data = new WeatherData();
        $data->InternalConditionId = WeatherCondition::Cloudy->value;
        $data->Temperature = -0.6;
        $data->AirPressure = 1013.5;
        $data->WindSpeed = 24.7;

        $this->weathercache->setWeatherData($data);

        $this->assertSame(-1, $this->weathercache->getTemperature());
        $this->assertSame(1014, $this->weathercache->getPressure());
        $this->assertSame(25, $this->weathercache->getWindSpeed());
    }

    public function testSetWeatherDataKeepsMissingMeasurementsEmpty(): void
    {
        $data = new WeatherData();
        $data->InternalConditionId = WeatherCondition::Cloudy->value;

        $this->weathercache->setWeatherData($data);

        $this->assertNull($this->weathercache->getTemperature());
        $this->assertNull($this->weathercache->getPressure());
        $this->assertNull($this->weathercache->getWindSpeed());
    }

    public function testSetWeatherDataUsesUnknownConditionWhenItIsMissing(): void
    {
        $this->weathercache->setWeatherid(WeatherCondition::Cloudy->value);

        $this->weathercache->setWeatherData(new WeatherData());

        $this->assertSame(WeatherCondition::Unknown->value, $this->weathercache->getWeatherid());
    }
}
