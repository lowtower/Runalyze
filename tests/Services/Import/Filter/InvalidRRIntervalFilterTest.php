<?php

declare(strict_types=1);

namespace App\Tests\Services\Import\Filter;

use App\Services\Import\Data\ActivityDataContainer;
use App\Services\Import\Exception\InvalidDataException;
use App\Services\Import\Filter\InvalidRRIntervalFilter;
use Monolog\Handler\TestHandler;
use Monolog\Logger;

final class InvalidRRIntervalFilterTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var InvalidRRIntervalFilter
     */
    protected $Filter;

    /**
     * @var ActivityDataContainer
     */
    protected $Container;

    protected function setUp(): void
    {
        $this->Filter = new InvalidRRIntervalFilter();
        $this->Container = new ActivityDataContainer();
    }

    public function testEmptyContainer(): void
    {
        $this->Filter->filter($this->Container);

        $this->assertEquals([], $this->Container->RRIntervals);
    }

    public function testSimpleExample(): void
    {
        $this->Container->RRIntervals = [723, 751, 0, 739, 760, 0, 747];

        $this->Filter->filter($this->Container);

        $this->assertEquals([723, 751, 739, 760, 747], $this->Container->RRIntervals);
    }

    public function testOnlyZeros(): void
    {
        $this->Container->RRIntervals = [0, 0, 0];

        $this->Filter->filter($this->Container);

        $this->assertEquals([], $this->Container->RRIntervals);
    }

    public function testStrictMode(): void
    {
        $this->Container->RRIntervals = [469, 0, 471];

        $this->expectException(InvalidDataException::class);

        $this->Filter->filter($this->Container, true);
    }

    public function testLogMessageInNonStrictMode(): void
    {
        $handler = new TestHandler();
        $filter = new InvalidRRIntervalFilter(new Logger('test', [$handler]));
        $this->Container->RRIntervals = [723, 751, 0, 739, 760, 0, 747];

        $filter->filter($this->Container);

        $this->assertTrue($handler->hasWarningThatContains('2 invalid'));
        $this->assertEquals([723, 751, 739, 760, 747], $this->Container->RRIntervals);
    }
}
