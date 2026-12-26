<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Import\Data;

use Runalyze\Bundle\CoreBundle\Services\Import\Data\ContinuousData;

final class ContinuousDataTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var ContinuousData
     */
    protected $Data;

    protected function setUp(): void
    {
        $this->Data = new ContinuousData();
    }

    public function testPropertyAccessByName(): void
    {
        foreach ($this->Data->getPropertyNamesOfArrays() as $name) {
            $this->assertIsArray($this->Data->{$name}, 'Can\'t access property "' . $name . '".');
        }
    }

    public function testTotalDurationAndDistance(): void
    {
        $this->Data->Time = [1, 2, 3, 4, 5, 6];
        $this->Data->Distance = [0.005, 0.011, 0.016, 0.020, 0.024, 0.026];

        $this->assertEquals(6, $this->Data->getTotalDuration());
        $this->assertEqualsWithDelta(0.026, $this->Data->getTotalDistance(), PHP_FLOAT_EPSILON);
    }

    public function testTotalDurationAndDistanceIfNotPresent(): void
    {
        $this->Data->HeartRate = [126, 128, 129, 130, 130, 133];

        $this->assertNull($this->Data->getTotalDuration());
        $this->assertNull($this->Data->getTotalDistance());
    }

    public function testTotalDurationAndDistanceForEmptyArrays(): void
    {
        $this->Data->Time = [0, 0, 0, 0, 0, 0];
        $this->Data->Distance = [0.0, 0.0, 0.0, 0.0, 0.0, 0.0];
        $this->Data->HeartRate = [126, 128, 129, 130, 130, 133];

        $this->assertNull($this->Data->getTotalDuration());
        $this->assertNull($this->Data->getTotalDistance());
    }
}
