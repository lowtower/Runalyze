<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Import;

use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityContext;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\Import\ActivityContextAdapterFactory;
use Runalyze\Bundle\CoreBundle\Services\Import\WeatherForecast;
use Runalyze\Service\RouteNameEvaluation\RouteNameEval;
use Runalyze\Service\RouteNameEvaluation\RouteNameEvalFactory;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Translation\TranslatorRegistry;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class ActivityContextAdapterFactoryTest extends TestCase
{
    public function testRouteNameEvalIsResolvedOnceAndReusedAcrossMultipleAdapters(): void
    {
        $routeNameEvalFactory = $this->createMock(RouteNameEvalFactory::class);
        $routeNameEvalFactory->expects($this->once())
            ->method('getInstance')
            ->willReturn($this->createStub(RouteNameEval::class));

        $factory = new ActivityContextAdapterFactory($this->createStub(WeatherForecast::class), $this->createStub(TrainingRepository::class), $routeNameEvalFactory);

        $context = new ActivityContext($this->createStub(Training::class), translator: new FakeTranslator());
        $factory->getAdapterFor($context);
        $factory->getAdapterFor($context);
    }

    public function testEachCallToGetAdapterForReturnsANewAdapterInstance(): void
    {
        $routeNameEvalFactory = $this->createStub(RouteNameEvalFactory::class);
        $routeNameEvalFactory->method('getInstance')
            ->willReturn($this->createStub(RouteNameEval::class));

        $property = new ReflectionProperty(TranslatorRegistry::class, 'translator');
        $originalTranslator = $property->getValue();
        $property->setValue(null, null);

        try {
            $factory = new ActivityContextAdapterFactory($this->createStub(WeatherForecast::class), $this->createStub(TrainingRepository::class), $routeNameEvalFactory);
            $context = new ActivityContext($this->createStub(Training::class), translator: new FakeTranslator());

            $this->assertNotSame($factory->getAdapterFor($context), $factory->getAdapterFor($context));
            $this->assertFalse(TranslatorRegistry::has());
        } finally {
            $property->setValue(null, $originalTranslator);
        }
    }
}
