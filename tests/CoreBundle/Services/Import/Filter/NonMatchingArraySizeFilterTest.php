<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Import\Filter;

use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Runalyze\Bundle\CoreBundle\Services\Import\Data\ActivityDataContainer;
use Runalyze\Bundle\CoreBundle\Services\Import\Exception\InvalidDataException;
use Runalyze\Bundle\CoreBundle\Services\Import\Filter\NonMatchingArraySizeFilter;

final class NonMatchingArraySizeFilterTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var NonMatchingArraySizeFilter
     */
    protected $Filter;

    /**
     * @var ActivityDataContainer
     */
    protected $Container;

    protected function setUp(): void
    {
        $this->Filter = new NonMatchingArraySizeFilter();
        $this->Container = new ActivityDataContainer();
    }

    public function testEmptyContainer(): void
    {
        $before = clone $this->Container->ContinuousData;

        $this->Filter->filter($this->Container);

        $this->assertEquals($before, $this->Container->ContinuousData);
    }

    public function testExampleWithoutAnyNonMatchingArraySizes(): void
    {
        $this->Container->ContinuousData->Time = [300, 600, 900, 1200, 1500];
        $this->Container->ContinuousData->Distance = [1.0, 2.0, 3.0, 4.0, 5.0];
        $this->Container->ContinuousData->HeartRate = [120, 122, 121, 122, 125];

        $this->Filter->filter($this->Container);

        $this->assertCount(5, $this->Container->ContinuousData->Time);
        $this->assertCount(5, $this->Container->ContinuousData->Distance);
        $this->assertCount(5, $this->Container->ContinuousData->HeartRate);
    }

    public function testRecoverableNonMatchingArraySize(): void
    {
        $this->Container->ContinuousData->Time = [300, 600, 900, 1200];
        $this->Container->ContinuousData->Distance = [1.0, 2.0, 3.0, 4.0, 5.0];
        $this->Container->ContinuousData->HeartRate = [120, 122, 121, 122, 125];

        $handler = new TestHandler();
        $filter = new NonMatchingArraySizeFilter(new Logger('test', [$handler]));
        $filter->filter($this->Container);

        $this->assertEquals([300, 600, 900, 1200], $this->Container->ContinuousData->Time);
        $this->assertEquals([1.0, 2.0, 3.0, 4.0], $this->Container->ContinuousData->Distance);
        $this->assertEquals([120, 122, 121, 122], $this->Container->ContinuousData->HeartRate);

        $this->assertTrue($handler->hasWarningThatContains('fixed'));
    }

    public function testStrictMode(): void
    {
        $this->Container->ContinuousData->Time = [300, 600, 900, 1200];
        $this->Container->ContinuousData->Distance = [1.0, 2.0, 3.0, 4.0, 5.0];

        $this->expectException(InvalidDataException::class);

        $this->Filter->filter($this->Container, true);
    }

    public function testUnrecoverableSizeMismatch(): void
    {
        $this->Container->ContinuousData->Time = range(0.0, 314.0, 1.0);
        $this->Container->ContinuousData->Distance = range(0.01, 0.27, 0.01);

        $this->expectException(InvalidDataException::class);

        $this->Filter->filter($this->Container, false);
    }
}
