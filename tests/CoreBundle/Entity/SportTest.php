<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Entity;

use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Metrics\Velocity\Unit\PaceEnum;
use Runalyze\Profile\Sport\Generic;
use Runalyze\Profile\Sport\SportProfile;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class SportTest extends \PHPUnit\Framework\TestCase
{
    protected Sport $Sport;

    protected function setUp(): void
    {
        $this->Sport = new Sport();
    }

    public function testEmptyEntity(): void
    {
        $this->assertSame(PaceEnum::KILOMETER_PER_HOUR, $this->Sport->getSpeed());

        $this->assertFalse($this->Sport->hasInternalSportId());
        $this->assertInstanceOf(Generic::class, $this->Sport->getInternalSport());
        $this->assertTrue($this->Sport->getInternalSport()->isCustom());
    }

    public function testRunningAndCycling(): void
    {
        $this->Sport->setInternalSportId(SportProfile::RUNNING);

        $this->assertTrue($this->Sport->hasInternalSportId());
        $this->assertTrue($this->Sport->getInternalSport()->isRunning());

        $this->Sport->setInternalSportId(SportProfile::CYCLING);

        $this->assertTrue($this->Sport->hasInternalSportId());
        $this->assertTrue($this->Sport->getInternalSport()->isCycling());
    }

    public function testHeartRateZoneBoundsAreSortedAndCanBeCleared(): void
    {
        $this->assertNull($this->Sport->getHrZoneBounds());

        $this->Sport->setHrZoneBounds(['170', '120', '150']);

        $this->assertSame(['120', '150', '170'], $this->Sport->getHrZoneBounds());

        $this->Sport->setHrZoneBounds(null);

        $this->assertNull($this->Sport->getHrZoneBounds());
    }
}
