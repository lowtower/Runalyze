<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Weather;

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

    public function testTimestamps(): void
    {
        $this->assertFalse($this->object->hasDateTime());

        $this->object->setDateTime(new \DateTime());
        $this->assertTrue($this->object->hasDateTime());
        $this->assertFalse($this->object->isOlderThan());

        $this->object->setDateTime(new \DateTime()->setTimestamp(time() - 2 * 86400));
        $this->assertTrue($this->object->isOlderThan());

        $this->object->setDateTime(new \DateTime()->setTimestamp(time() - 7100));
        $this->assertFalse($this->object->isOlderThan(7200));
    }

    public function testName(): void
    {
        $this->assertSame('', $this->object->name());

        $this->object->setLocationName('Kaiserslautern, de');

        $this->assertSame('Kaiserslautern, de', $this->object->name());
    }

    public function testDateTime(): void
    {
        $dateTime = new \DateTime('2015-01-01 06:00:00');
        $this->object->setDateTime($dateTime);

        $this->assertSame($dateTime, $this->object->dateTime());
        $this->assertSame($dateTime->getTimestamp(), $this->object->timestamp());
    }

    public function testGeohashWithoutPosition(): void
    {
        $this->assertNull($this->object->geohash());
    }

    public function testGeohash(): void
    {
        $this->object->setGeohash('u0v9zkvmyk2e');

        $this->assertTrue($this->object->hasPosition());
        $this->assertSame('u0v9zkvmyk2e', $this->object->geohash());
    }
}
