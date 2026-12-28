<?php

declare(strict_types=1);

namespace App\Tests\Controller\Activity;

use App\Controller\Activity\CreateController;
use App\Services\Import\Data\ActivityDataContainer;
use App\Services\Import\Exception\ParserException;
use App\Services\Import\FileImportResult;
use App\Services\Import\FileImportResultCollection;
use LogicException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class CreateControllerFindFirstActivityDataContainerTest extends TestCase
{
    private function invokeFindFirstActivityDataContainer(FileImportResultCollection $results): ActivityDataContainer
    {
        $controller = new ReflectionClass(CreateController::class)->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(CreateController::class, 'findFirstActivityDataContainer');

        return $method->invoke($controller, $results);
    }

    public function testReturnsTheOnlyContainerWhenTheFirstResultSucceeded(): void
    {
        $container = new ActivityDataContainer();
        $results = new FileImportResultCollection([
            new FileImportResult([$container], 'a.fit', 'a.fit'),
        ]);

        $this->assertSame($container, $this->invokeFindFirstActivityDataContainer($results));
    }

    public function testSkipsAnEarlierFailedResultAndReturnsTheContainerOfALaterSuccessfulResult(): void
    {
        $container = new ActivityDataContainer();
        $results = new FileImportResultCollection([
            new FileImportResult([], 'a.fit', 'a.fit', new ParserException('could not parse a.fit')),
            new FileImportResult([$container], 'b.fit', 'b.fit'),
        ]);

        $this->assertSame($container, $this->invokeFindFirstActivityDataContainer($results));
    }

    public function testThrowsWhenNoResultInTheCollectionContainsAnActivity(): void
    {
        $results = new FileImportResultCollection([
            new FileImportResult([], 'a.fit', 'a.fit', new ParserException('could not parse a.fit')),
        ]);

        $this->expectException(LogicException::class);

        $this->invokeFindFirstActivityDataContainer($results);
    }
}
