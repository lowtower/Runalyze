<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Pause;

use Runalyze\Bundle\CoreBundle\Component\Activity\Pause\Pause;

final class PauseTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var Pause
     */
    protected $Pause;

    protected function setUp(): void
    {
        $this->Pause = new Pause(42, 314);
    }

    public function testConstructor(): void
    {
        $this->assertEquals(42, $this->Pause->getTimeIndex());
        $this->assertEquals(314, $this->Pause->getDuration());

        $this->assertFalse($this->Pause->hasHeartRateDetails());
        $this->assertNull($this->Pause->getHeartRateAtStart());
        $this->assertNull($this->Pause->getHeartRateAtEnd());

        $this->assertFalse($this->Pause->hasRecoveryDetails());
        $this->assertNull($this->Pause->getHeartRateAtRecovery());
        $this->assertNull($this->Pause->getTimeUntilRecovery());

        $this->assertFalse($this->Pause->hasPerformanceCondition());
        $this->assertNull($this->Pause->getPerformanceCondition());
    }

    public function testHeartRateDetails(): void
    {
        $this->Pause->setHeartRateDetails(163, 142);

        $this->assertTrue($this->Pause->hasHeartRateDetails());
        $this->assertEquals(163, $this->Pause->getHeartRateAtStart());
        $this->assertEquals(142, $this->Pause->getHeartRateAtEnd());
    }

    public function testHeartRateRecoveryDetails(): void
    {
        $this->Pause->setRecoveryDetails(112, 120);

        $this->assertTrue($this->Pause->hasRecoveryDetails());
        $this->assertEquals(112, $this->Pause->getHeartRateAtRecovery());
        $this->assertEquals(120, $this->Pause->getTimeUntilRecovery());
    }

    public function testPerformanceCondition(): void
    {
        $this->Pause->setPerformanceCondition(-4);

        $this->assertTrue($this->Pause->hasPerformanceCondition());
        $this->assertEquals(-4, $this->Pause->getPerformanceCondition());
    }

    public function testFractionalHeartRatesAreRounded(): void
    {
        $this->Pause->setHeartRateDetails(162.6, 141.4);

        $this->assertSame(163, $this->Pause->getHeartRateAtStart());
        $this->assertSame(141, $this->Pause->getHeartRateAtEnd());
    }
}
