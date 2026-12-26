<?php

declare(strict_types=1);

namespace App\Tests\Services\Import\Filter;

use App\Component\Activity\Pause\Pause;
use App\Services\Import\Data\ActivityDataContainer;
use App\Services\Import\Exception\InvalidDataException;
use App\Services\Import\Filter\NegativePauseFilter;
use Monolog\Handler\TestHandler;
use Monolog\Logger;

final class NegativePauseFilterTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var NegativePauseFilter
     */
    protected $Filter;

    /**
     * @var ActivityDataContainer
     */
    protected $Container;

    protected function setUp(): void
    {
        $this->Filter = new NegativePauseFilter();
        $this->Container = new ActivityDataContainer();
    }

    public function testEmptyContainer(): void
    {
        $this->Filter->filter($this->Container);

        $this->assertEmpty($this->Container->Pauses);
    }

    public function testExampleWithoutAnyInvalidPause(): void
    {
        $this->Container->Pauses->add(new Pause(117, 23));
        $this->Container->Pauses->add(new Pause(251, 19));
        $this->Container->Pauses->add(new Pause(506, 2));

        $this->Filter->filter($this->Container);

        $this->assertCount(3, $this->Container->Pauses);
    }

    public function testInvalidPause(): void
    {
        $this->Container->Pauses->add(new Pause(117, -12));
        $this->Container->Pauses->add(new Pause(251, 0));
        $this->Container->Pauses->add(new Pause(506, 2));

        $this->Filter->filter($this->Container);

        $this->assertCount(1, $this->Container->Pauses);
        $this->assertSame([506, 2.0], [$this->Container->Pauses[0]->getTimeIndex(), $this->Container->Pauses[0]->getDuration()]);
    }

    public function testStrictMode(): void
    {
        $this->Container->Pauses->add(new Pause(117, -12));

        $this->expectException(InvalidDataException::class);

        $this->Filter->filter($this->Container, true);
    }

    public function testLogMessageInNonStrictMode(): void
    {
        $handler = new TestHandler();
        $filter = new NegativePauseFilter(new Logger('test', [$handler]));
        $this->Container->Pauses->add(new Pause(117, -12));

        $filter->filter($this->Container);

        $this->assertTrue($handler->hasWarningThatContains('of -12s removed'));
        $this->assertEmpty($this->Container->Pauses);
    }
}
