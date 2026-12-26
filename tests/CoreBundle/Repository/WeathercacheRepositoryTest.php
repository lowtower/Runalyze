<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Repository;

use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherCondition;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherData;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherSource;
use Runalyze\Bundle\CoreBundle\Entity\Weathercache;
use Runalyze\Bundle\CoreBundle\Repository\WeathercacheRepository;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Location;

#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
final class WeathercacheRepositoryTest extends AbstractRepositoryTestCase
{
    protected WeathercacheRepository $Repository;

    protected Location $Location;

    protected function setUp(): void
    {
        parent::setUp();

        $this->Repository = $this->getEntityManager()
            ->getRepository(Weathercache::class);

        $this->Location = new Location();
        $this->Location->setGeohash('u1xjn3n74zxv');
        $this->Location->setDateTime(new \DateTime()->setTimestamp(1234567890));
    }

    protected function insertExampleWeatherData(): void
    {
        $cache = new Weathercache();
        $cache->setGeohash('u1xjn3n74zxv');
        $cache->setTime(1234567890);
        $cache->setTemperature(10);
        $cache->setWindSpeed(25);
        $cache->setWindDeg(302);
        $cache->setHumidity(86);
        $cache->setPressure(1033);
        $cache->setWeatherid(WeatherCondition::Cloudy->value);
        $cache->setWeatherSource(WeatherSource::OpenWeatherMap->value);

        $this->Repository->save($cache);
    }

    public function testEmptyCache(): void
    {
        $this->assertNull($this->Repository->getCachedWeatherDataFor($this->Location, 1800));
    }

    public function testFetchingCachedWeatherData(): void
    {
        $this->insertExampleWeatherData();

        $result = $this->Repository->getCachedWeatherDataFor($this->Location, 1800);

        $this->assertInstanceOf(\Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherData::class, $result);
        $this->assertEquals(10, $result->Temperature);
        $this->assertEquals(25, $result->WindSpeed);
        $this->assertSame(302, $result->WindDirection);
        $this->assertSame(86, $result->Humidity);
        $this->assertEquals(1033, $result->AirPressure);
        $this->assertSame(WeatherCondition::Cloudy->value, $result->InternalConditionId);
        $this->assertSame(WeatherSource::OpenWeatherMap->value, $result->Source);
    }

    public function testWrongGeohashOrTime(): void
    {
        $this->insertExampleWeatherData();

        $this->Location->setGeohash('u1xm2f8jc');

        $this->assertNull($this->Repository->getCachedWeatherDataFor($this->Location, 1800));

        $this->Location->setGeohash('u1xjn3n74zxv');
        $this->Location->setDateTime(new \DateTime()->setTimestamp(9876543210));

        $this->assertNull($this->Repository->getCachedWeatherDataFor($this->Location, 1800));
    }

    public function testLocationWithoutPositionOrTimeHasNoCachedWeatherData(): void
    {
        $this->insertExampleWeatherData();

        $withoutPosition = new Location();
        $withoutPosition->setDateTime(new \DateTime()->setTimestamp(1234567890));
        $withoutTime = new Location();
        $withoutTime->setGeohash('u1xjn3n74zxv');

        $this->assertNull($this->Repository->getCachedWeatherDataFor($withoutPosition, 1800));
        $this->assertNull($this->Repository->getCachedWeatherDataFor($withoutTime, 1234567890));
    }

    public function testTimeTolerance(): void
    {
        $this->insertExampleWeatherData();

        $this->Location->setDateTime(new \DateTime()->setTimestamp(1234567890 - 1800 + 1));

        $this->assertInstanceOf(\Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherData::class, $this->Repository->getCachedWeatherDataFor($this->Location, 1800));

        $this->Location->setDateTime(new \DateTime()->setTimestamp(1234567890 + 1800 - 1));

        $this->assertInstanceOf(\Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherData::class, $this->Repository->getCachedWeatherDataFor($this->Location, 1800));
        $this->assertNull($this->Repository->getCachedWeatherDataFor($this->Location, 1700));
    }

    public function testWeatherDataIsCachedOnlyOnce(): void
    {
        $data = new WeatherData();
        $data->Temperature = 12;
        $data->WindSpeed = 6.34;

        $this->Repository->cacheWeatherData($data, $this->Location);
        $data->Temperature = 15;
        $this->Repository->cacheWeatherData($data, $this->Location);

        $cached = $this->Repository->getCachedWeatherDataFor($this->Location, 1800);
        $this->assertSame(1, $this->Repository->count());
        $this->assertSame(12, $cached?->Temperature);
        $this->assertSame(6, $cached->WindSpeed);
    }

    public function testWeatherDataThatIsStoredAtTheSameTimeKeepsTheEntityManagerUsable(): void
    {
        $repository = $this->getMockBuilder(WeathercacheRepository::class)
            ->setConstructorArgs([self::getContainer()->get('doctrine')])
            ->onlyMethods(['getCachedWeatherDataFor'])
            ->getMock();
        $repository->expects($this->exactly(2))
            ->method('getCachedWeatherDataFor')
            ->willReturn(null);

        $repository->cacheWeatherData(new WeatherData(), $this->Location);
        $repository->cacheWeatherData(new WeatherData(), $this->Location);

        $this->assertTrue($this->getEntityManager()->isOpen());
        $this->assertSame(1, $this->Repository->count());
    }

    public function testWeatherDataWithoutPositionOrTimeIsNotCached(): void
    {
        $withoutTime = new Location();
        $withoutTime->setGeohash('u1xjn3n74zxv');
        $withoutPosition = new Location();
        $withoutPosition->setDateTime(new \DateTime());

        $this->Repository->cacheWeatherData(new WeatherData(), $withoutTime);
        $this->Repository->cacheWeatherData(new WeatherData(), $withoutPosition);

        $this->assertSame(0, $this->Repository->count());
    }
}
