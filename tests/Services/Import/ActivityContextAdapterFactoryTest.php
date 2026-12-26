<?php

declare(strict_types=1);

namespace App\Tests\Services\Import;

use App\Component\Activity\ActivityContext;
use App\Entity\Route;
use App\Entity\Sport;
use App\Entity\Training;
use App\Repository\TrainingRepository;
use App\Services\Import\ActivityContextAdapterFactory;
use App\Services\Import\WeatherForecast;
use App\Services\RouteNameEvaluation\RouteNameEval;
use PHPUnit\Framework\TestCase;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class ActivityContextAdapterFactoryTest extends TestCase
{
    public function testAdaptersUseTheInjectedEvaluator(): void
    {
        $route = $this->createStub(Route::class);
        $route->method('hasGeohashes')->willReturn(true);
        $sport = $this->createStub(Sport::class);
        $activity = $this->createStub(Training::class);
        $activity->method('hasRoute')->willReturn(true);
        $activity->method('getRoute')->willReturn($route);
        $activity->method('getSport')->willReturn($sport);
        $activity->method('getDistance')->willReturn(10.0);

        $evaluator = $this->createMock(RouteNameEval::class);
        $evaluator->expects($this->exactly(2))
            ->method('evaluate')
            ->with($sport, $route, 10.0)
            ->willReturn(null);

        $factory = new ActivityContextAdapterFactory($this->createStub(WeatherForecast::class), $this->createStub(TrainingRepository::class), $evaluator);
        $context = new ActivityContext($activity);
        $this->assertFalse($factory->getAdapterFor($context)->guessRouteDetails());
        $this->assertFalse($factory->getAdapterFor($context)->guessRouteDetails());
    }

    public function testEachCallToGetAdapterForReturnsANewAdapterInstance(): void
    {
        $factory = new ActivityContextAdapterFactory($this->createStub(WeatherForecast::class), $this->createStub(TrainingRepository::class), $this->createStub(RouteNameEval::class));
        $context = new ActivityContext($this->createStub(Training::class));

        $this->assertNotSame($factory->getAdapterFor($context), $factory->getAdapterFor($context));
    }
}
