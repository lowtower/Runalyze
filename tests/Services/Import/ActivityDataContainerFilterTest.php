<?php

declare(strict_types=1);

namespace App\Tests\Services\Import;

use App\Component\Activity\Pause\Pause;
use App\Services\Import\ActivityDataContainerFilter;
use App\Services\Import\Data\ActivityDataContainer;
use App\Services\Import\Exception\InvalidDataException;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class ActivityDataContainerFilterTest extends TestCase
{
    public function testFixesAllKindsOfInvalidDataAndLogsThem(): void
    {
        $handler = new TestHandler();
        $container = new ActivityDataContainer();
        $container->RRIntervals = [600, 0, 620];
        $container->ContinuousData->Time = [1, 2, 1, 3, 4];
        $container->ContinuousData->Distance = [0.1, 0.2, 0.19, 0.3];
        $container->Pauses->add(new Pause(2, -1.0));
        $container->ActivityData->MaxHeartRate = 255;

        new ActivityDataContainerFilter(new Logger('test', [$handler]))->filter($container);

        $this->assertSame([600, 620], $container->RRIntervals);
        $this->assertSame([1, 2, 3], $container->ContinuousData->Time);
        $this->assertSame([0.1, 0.2, 0.3], $container->ContinuousData->Distance);
        $this->assertTrue($container->Pauses->isEmpty());
        $this->assertNull($container->ActivityData->MaxHeartRate);
        $this->assertTrue($handler->hasWarningThatContains('invalid r-r intervals removed'));
        $this->assertTrue($handler->hasWarningThatContains('negative distance'));
        $this->assertTrue($handler->hasWarningThatContains('negative duration'));
        $this->assertTrue($handler->hasWarningThatContains('Negative time step'));
        $this->assertTrue($handler->hasWarningThatContains('Non-matching array sizes fixed'));
        $this->assertTrue($handler->hasWarningThatContains('for MaxHeartRate'));
    }

    public function testRejectsDataThatCannotBeFixed(): void
    {
        $container = new ActivityDataContainer();
        $container->ContinuousData->Time = [1, 2, 3, 4, 5];
        $container->ContinuousData->HeartRate = [120];

        $this->expectException(InvalidDataException::class);

        new ActivityDataContainerFilter()->filter($container);
    }

    public function testLogsTheTechnicalReasonOfAFailureWithoutThePath(): void
    {
        $handler = new TestHandler();
        $exception = new InvalidDataException('Negative time step #1 of -5s detected.');

        new ActivityDataContainerFilter(new Logger('test', [$handler]))->logFailure('/var/import/run.fit', $exception);

        $this->assertCount(1, $handler->getRecords());
        $this->assertSame('Activity data of run.fit cannot be used.', $handler->getRecords()[0]->message);
        $this->assertSame($exception, $handler->getRecords()[0]->context['exception']);
    }
}
