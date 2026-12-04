<?php

declare(strict_types=1);

namespace Runalyze\Tests\Parser\Activity\Common\Filter;

use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Runalyze\Parser\Activity\Common\Data\ActivityDataContainer;
use Runalyze\Parser\Activity\Common\Exception\InvalidDataException;
use Runalyze\Parser\Activity\Common\Filter\NegativeDistanceStepFilter;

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
        $this->Container = new ActivityDataContainer(new \Runalyze\Tests\Fake\FakeTranslator());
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
        $this->Filter->setLogger(new Logger('test', [$handler]));
        $this->Filter->filter($this->Container);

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
