<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Smoke;

use ReflectionClass;
use ReflectionProperty;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\EventListener\RecalculationTasksPerformerListener;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationUpdater;
use Runalyze\Bundle\CoreBundle\Services\Recalculation\RecalculationManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpKernel\EventListener\LocaleAwareListener;
use Symfony\Component\HttpKernel\KernelEvents;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
final class EventSubscribersTest extends KernelTestCase
{
    private EventDispatcherInterface $eventDispatcher;

    protected function setUp(): void
    {
        $this->eventDispatcher = self::getContainer()->get('event_dispatcher');
    }

    public function testCount(): void
    {
        $eventSubscriberClasses = [];

        foreach ($this->eventDispatcher->getListeners() as $listeners) {
            foreach ($listeners as $listener) {
                $this->assertIsArray($listener);
                $this->assertIsObject($listener[0]);
                $listenerClass = $listener[0]::class;

                // skip native ones
                if (
                    str_starts_with($listenerClass, 'Symfony')
                    || str_starts_with($listenerClass, 'Sensio')
                    || str_starts_with($listenerClass, 'Scheb')
                ) {
                    continue;
                }

                $eventSubscriberClasses[] = $listenerClass;
            }
        }

        $this->assertCount(11, $eventSubscriberClasses);
    }

    public function testNarrowCounts(): void
    {
        $this->assertCount(
            16,
            $this->eventDispatcher->getListeners(KernelEvents::RESPONSE)
        );

        $this->assertCount(
            15,
            $this->eventDispatcher->getListeners(KernelEvents::REQUEST)
        );

        $priorities = [];

        foreach ($this->eventDispatcher->getListeners(KernelEvents::RESPONSE) as $listener) {
            if (is_array($listener) && $listener[0] instanceof LocaleAwareListener && $listener[1] === 'onKernelResponse') {
                $priorities[] = $this->eventDispatcher->getListenerPriority(KernelEvents::RESPONSE, $listener);
            }
        }

        $this->assertSame([-255], $priorities);
    }

    public function testRecalculationServicesRemainLazyInTheApplicationContainer(): void
    {
        $listener = null;

        foreach ($this->eventDispatcher->getListeners(KernelEvents::TERMINATE) as $candidate) {
            if (is_array($candidate) && $candidate[0] instanceof RecalculationTasksPerformerListener) {
                $listener = $candidate[0];
                break;
            }
        }

        $this->assertInstanceOf(RecalculationTasksPerformerListener::class, $listener);

        $manager = new ReflectionProperty(RecalculationTasksPerformerListener::class, 'Manager')->getValue($listener);
        $this->assertInstanceOf(RecalculationManager::class, $manager);

        $reflection = new ReflectionClass($manager);
        $this->assertTrue($reflection->isUninitializedLazyObject($manager));

        $listener->onTerminate();

        $this->assertTrue($reflection->isUninitializedLazyObject($manager));
        $this->assertSame(0, $manager->getNumberOfScheduledTasksFor(new Account(1_700_000_000)));
        $this->assertFalse($reflection->isUninitializedLazyObject($manager));

        $updater = new ReflectionProperty(RecalculationManager::class, 'ConfigurationUpdater')->getValue($manager);
        $this->assertInstanceOf(ConfigurationUpdater::class, $updater);
        $this->assertTrue(new ReflectionClass($updater)->isUninitializedLazyObject($updater));
    }

    public function testControllerBuild(): void
    {
        $nonPluginControllerCount = 0;

        foreach (self::getContainer()->getServiceIds() as $serviceId) {
            if (! str_ends_with($serviceId, 'Controller')) {
                continue;
            }

            // check only our controllers
            if (! str_starts_with($serviceId, 'Runalyze')) {
                continue;
            }

            // make sure all controllers are still instantiated
            $controller = self::getContainer()->get($serviceId);
            $this->assertInstanceOf(AbstractController::class, $controller);

            if (! str_starts_with($serviceId, 'Runalyze\\Plugins\\')) {
                ++$nonPluginControllerCount;
            }
        }

        $this->assertSame(36, $nonPluginControllerCount);
    }
}
