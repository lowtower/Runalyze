<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\WeatherForecast;

use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Location;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class LocationTest extends \PHPUnit\Framework\TestCase
{
    protected Location $object;

    protected function setUp(): void
    {
        $this->object = new Location();
    }

    public function testPosition(): void
    {
        $this->assertFalse($this->object->hasPosition());
        $this->object->setPosition(0, 0);
        $this->assertFalse($this->object->hasPosition());
        $this->object->setPosition(49.9, 7.7);
        $this->assertTrue($this->object->hasPosition());
    }

    public function testLocation(): void
    {
        $this->assertFalse($this->object->hasLocationName());
        $this->object->setLocationName('');
        $this->assertFalse($this->object->hasLocationName());
        $this->object->setLocationName('Kaiserslautern, de');
        $this->assertTrue($this->object->hasLocationName());
    }

    public function testAgeIsComparedWithTheGivenTime(): void
    {
        $now = new \DateTime('2026-07-01 12:00:00 UTC')->getTimestamp();

        $this->assertFalse($this->object->hasDateTime());
        $this->assertFalse($this->object->isOlderThan(7200, $now));

        $this->object->setDateTime(new \DateTime('2026-07-01 10:00:00 UTC'));

        $this->assertTrue($this->object->hasDateTime());
        $this->assertFalse($this->object->isOlderThan(7200, $now));
        $this->assertTrue($this->object->isOlderThan(7199, $now));
    }

    public function testForecastRequiresTimeAndEitherPositionOrName(): void
    {
        $this->object->setPosition(0.0, 7.7);
        $this->assertFalse($this->object->isValid());
        $this->object->setDateTime(new \DateTime());
        $this->assertTrue($this->object->isValid());

        $this->object->setTimezone('Europe/Berlin');
        $this->object->setGeohash('');
        $this->assertNull($this->object->getLatitude());
        $this->assertNull($this->object->getLongitude());
        $this->assertNull($this->object->getCoordinate());
        $this->assertFalse($this->object->isValid());

        $this->object->setLocationName('Berlin');
        $this->assertTrue($this->object->isValid());
        $this->assertSame('Europe/Berlin', $this->object->getTimezone());
        $this->object->setDateTime(null);
        $this->assertNull($this->object->getTimestamp());
        $this->assertFalse($this->object->isValid());
    }

    public function testName(): void
    {
        $this->assertSame('', $this->object->getLocationName());

        $this->object->setLocationName('Kaiserslautern, de');

        $this->assertSame('Kaiserslautern, de', $this->object->getLocationName());
    }

    public function testDateTime(): void
    {
        $dateTime = new \DateTime('2015-01-01 06:00:00');
        $this->object->setDateTime($dateTime);

        $this->assertSame($dateTime, $this->object->getDateTime());
        $this->assertSame($dateTime->getTimestamp(), $this->object->getTimestamp());
    }

    public function testGeohashWithoutPosition(): void
    {
        $this->assertNull($this->object->getGeohash());
    }

    public function testGeohash(): void
    {
        $this->object->setGeohash('u0v9zkvmyk2e');

        $this->assertTrue($this->object->hasPosition());
        $this->assertSame('u0v9zkvmyk2e', $this->object->getGeohash());
    }
}
