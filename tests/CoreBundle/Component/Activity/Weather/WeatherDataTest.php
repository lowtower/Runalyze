<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Weather;

use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherData;

final class WeatherDataTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var WeatherData
     */
    protected $FirstData;

    /**
     * @var WeatherData
     */
    protected $SecondData;

    protected function setUp(): void
    {
        $this->FirstData = new WeatherData();
        $this->SecondData = new WeatherData();
    }

    public function testThatMergeWorksWithEmptyObjects(): void
    {
        $this->FirstData->fillFrom($this->SecondData);

        $this->assertTrue($this->FirstData->isEmpty());
    }

    public function testMergingWithSomeData(): void
    {
        $this->FirstData->Temperature = 0;
        $this->SecondData->Temperature = 3;
        $this->SecondData->Condition = 'sunny';

        $this->FirstData->fillFrom($this->SecondData);

        $this->assertSame(0, $this->FirstData->Temperature);
        $this->assertEquals('sunny', $this->FirstData->Condition);
    }
}
