<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Import\Filter;

use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Runalyze\Bundle\CoreBundle\Services\Import\Data\ActivityDataContainer;
use Runalyze\Bundle\CoreBundle\Services\Import\Exception\InvalidDataException;
use Runalyze\Bundle\CoreBundle\Services\Import\Filter\NegativeDistanceStepFilter;

final class NegativeDistanceStepFilterTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var NegativeDistanceStepFilter
     */
    protected $Filter;

    /**
     * @var ActivityDataContainer
     */
    protected $Container;

    protected function setUp(): void
    {
        $this->Filter = new NegativeDistanceStepFilter();
        $this->Container = new ActivityDataContainer();
    }

    public function testEmptyContainer(): void
    {
        $originalContainer = clone $this->Container;
        $this->Filter->filter($this->Container);

        $this->assertEquals($originalContainer, $this->Container);
    }

    public function testExampleWithoutAnyInvalidDistanceSteps(): void
    {
        $this->Container->ContinuousData->Distance = [1.0, 2.0, 3.0, 4.0, 5.0];

        $this->Filter->filter($this->Container);

        $this->assertCount(5, $this->Container->ContinuousData->Distance);
    }

    public function testFixMissingDistanceStep(): void
    {
        $this->Container->ContinuousData->Distance = [1.0, 2.0, 0.0, 4.0, 5.0];

        $handler = new TestHandler();
        $filter = new NegativeDistanceStepFilter(logger: new Logger('test', [$handler]));
        $filter->filter($this->Container);

        $this->assertEquals([1.0, 2.0, 2.0, 4.0, 5.0], $this->Container->ContinuousData->Distance);

        $this->assertTrue($handler->hasWarningThatContains('fixed'));
    }

    public function testStrictMode(): void
    {
        $this->Container->ContinuousData->Distance = [1.0, 2.0, 0.0, 4.0, 5.0];

        $this->expectException(InvalidDataException::class);

        $this->Filter->filter($this->Container, true);
    }

    public function testUnrecoverableDistanceStep(): void
    {
        $this->Container->ContinuousData->Distance = [1.0, 2.0, 1.4, 1.6, 4.0, 5.0];

        $this->expectException(InvalidDataException::class);

        $this->Filter->filter($this->Container, false);
    }
}
