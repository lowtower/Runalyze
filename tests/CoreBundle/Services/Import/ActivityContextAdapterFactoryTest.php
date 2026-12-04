<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Import;

use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityContext;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\Import\ActivityContextAdapterFactory;
use Runalyze\Bundle\CoreBundle\Services\Import\WeatherForecast;
use Runalyze\Service\RouteNameEvaluation\RouteNameEval;
use Runalyze\Service\RouteNameEvaluation\RouteNameEvalFactory;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class ActivityContextAdapterFactoryTest extends TestCase
{
    public function testRouteNameEvalIsResolvedOnceAndReusedAcrossMultipleAdapters(): void
    {
        $routeNameEvalFactory = $this->createMock(RouteNameEvalFactory::class);
        $routeNameEvalFactory->expects($this->once())
            ->method('getInstance')
            ->willReturn($this->createStub(RouteNameEval::class));

        $factory = new ActivityContextAdapterFactory(
            $this->createStub(WeatherForecast::class),
            $this->createStub(TrainingRepository::class),
            $routeNameEvalFactory
        );

        $context = new ActivityContext($this->createStub(Training::class));
        $factory->getAdapterFor($context);
        $factory->getAdapterFor($context);
    }

    public function testEachCallToGetAdapterForReturnsANewAdapterInstance(): void
    {
        $routeNameEvalFactory = $this->createStub(RouteNameEvalFactory::class);
        $routeNameEvalFactory->method('getInstance')
            ->willReturn($this->createStub(RouteNameEval::class));

        $factory = new ActivityContextAdapterFactory(
            $this->createStub(WeatherForecast::class),
            $this->createStub(TrainingRepository::class),
            $routeNameEvalFactory
        );

        $context = new ActivityContext($this->createStub(Training::class));

        $this->assertNotSame($factory->getAdapterFor($context), $factory->getAdapterFor($context));
    }
}
