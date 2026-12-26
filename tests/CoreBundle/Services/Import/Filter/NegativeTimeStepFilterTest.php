<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Import\Filter;

use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Runalyze\Bundle\CoreBundle\Services\Import\Data\ActivityDataContainer;
use Runalyze\Bundle\CoreBundle\Services\Import\Exception\InvalidDataException;
use Runalyze\Bundle\CoreBundle\Services\Import\Filter\NegativeTimeStepFilter;

final class NegativeTimeStepFilterTest extends \PHPUnit\Framework\TestCase
{
    protected NegativeTimeStepFilter $Filter;

    protected ActivityDataContainer $Container;

    protected function setUp(): void
    {
        $this->Filter = new NegativeTimeStepFilter();
        $this->Container = new ActivityDataContainer();
    }

    public function testEmptyContainer(): void
    {
        $originalContainer = clone $this->Container;
        $this->Filter->filter($this->Container);

        $this->assertEquals($originalContainer, $this->Container);
    }

    public function testExampleWithoutAnyInvalidTimeSteps(): void
    {
        $this->Container->ContinuousData->Time = [1, 2, 3, 4, 5];
        $this->Container->ContinuousData->HeartRate = [120, 122, 121, 122, 120];

        $this->Filter->filter($this->Container);

        $this->assertCount(5, $this->Container->ContinuousData->Time);
        $this->assertCount(5, $this->Container->ContinuousData->HeartRate);
    }

    public function testRemovingShortInvalidTimeSteps(): void
    {
        $this->Container->ContinuousData->Time = [1, 2, 1, 2, 3];
        $this->Container->ContinuousData->HeartRate = [120, 122, 99, 122, 120];

        $handler = new TestHandler();
        $filter = new NegativeTimeStepFilter(new Logger('test', [$handler]));
        $filter->filter($this->Container);

        $this->assertEquals([1, 2, 2, 3], $this->Container->ContinuousData->Time);
        $this->assertEquals([120, 122, 122, 120], $this->Container->ContinuousData->HeartRate);

        $this->assertTrue($handler->hasWarningThatContains('of -1s removed'));
    }

    public function testStrictMode(): void
    {
        $this->Container->ContinuousData->Time = [1, 2, 1, 2, 3];

        $this->expectException(InvalidDataException::class);

        $this->Filter->filter($this->Container, true);
    }
}
