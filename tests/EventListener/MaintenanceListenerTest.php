<?php

declare(strict_types=1);

namespace App\Tests\EventListener;

use App\EventListener\MaintenanceListener;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelInterface;
use Twig\Environment;

#[Group('default')]
final class MaintenanceListenerTest extends TestCase
{
    public function testMaintenanceModeReturnsServiceUnavailableAndStopsPropagation(): void
    {
        $twig = $this->createMock(Environment::class);
        $twig->expects($this->once())->method('render')->with('maintenance.html.twig')->willReturn('Maintenance');

        $event = $this->requestEvent();
        new MaintenanceListener($twig, 'prod', true)->onKernelRequest($event);

        $response = $event->getResponse();
        $this->assertInstanceOf(\Symfony\Component\HttpFoundation\Response::class, $response);
        $this->assertSame(Response::HTTP_SERVICE_UNAVAILABLE, $response->getStatusCode());
        $this->assertSame('Maintenance', $response->getContent());
        $this->assertTrue($event->isPropagationStopped());
    }

    public function testDisabledMaintenanceDoesNotRenderResponse(): void
    {
        $event = $this->requestEvent();
        new MaintenanceListener($this->unusedTwig(), 'prod', false)->onKernelRequest($event);

        $this->assertFalse($event->hasResponse());
        $this->assertFalse($event->isPropagationStopped());
    }

    #[DataProvider('debugEnvironments')]
    public function testDebugEnvironmentsBypassMaintenance(string $environment): void
    {
        $event = $this->requestEvent();
        new MaintenanceListener($this->unusedTwig(), $environment, true)->onKernelRequest($event);

        $this->assertFalse($event->hasResponse());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function debugEnvironments(): iterable
    {
        yield 'development' => ['dev'];
        yield 'test' => ['test'];
    }

    #[DataProvider('allowedRoutes')]
    public function testAllowedRoutesBypassMaintenance(string $route): void
    {
        $event = $this->requestEvent($route);
        new MaintenanceListener($this->unusedTwig(), 'prod', true)->onKernelRequest($event);

        $this->assertFalse($event->hasResponse());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function allowedRoutes(): iterable
    {
        yield 'update' => ['update'];
        yield 'install' => ['install'];
        yield 'install start' => ['install_start'];
        yield 'install finish' => ['install_finish'];
        yield 'update start' => ['update_start'];
        yield 'admin' => ['admin'];
    }

    #[DataProvider('webUpdateRoutes')]
    public function testWebUpdateLoginRemainsReachableInMaintenance(string $route, bool $enabled): void
    {
        $twig = $this->createMock(Environment::class);
        $twig->expects($enabled ? $this->never() : $this->once())
            ->method('render')->with('maintenance.html.twig')->willReturn('Maintenance');

        $event = $this->requestEvent($route);
        new MaintenanceListener($twig, 'prod', true, $enabled ? 'no' : 'yes')->onKernelRequest($event);

        $this->assertSame(! $enabled, $event->hasResponse());
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function webUpdateRoutes(): iterable
    {
        yield 'update enabled' => ['update', true];
        yield 'system enabled' => ['admin_system', true];
        yield 'login enabled' => ['login', true];
        yield 'login check enabled' => ['login_check', true];
        yield 'system disabled' => ['admin_system', false];
        yield 'login disabled' => ['login', false];
        yield 'login check disabled' => ['login_check', false];
        yield 'accounts' => ['admin_accounts', false];
    }

    public function testMissingMaintenanceParameterDefaultsToDisabled(): void
    {
        $event = $this->requestEvent();
        new MaintenanceListener($this->unusedTwig(), 'prod')->onKernelRequest($event);

        $this->assertFalse($event->hasResponse());
    }

    private function unusedTwig(): Environment
    {
        $twig = $this->createMock(Environment::class);
        $twig->expects($this->never())->method('render');

        return $twig;
    }

    private function requestEvent(?string $route = null): RequestEvent
    {
        $request = new Request();

        if ($route !== null) {
            $request->attributes->set('_route', $route);
        }

        return new RequestEvent($this->createStub(KernelInterface::class), $request, KernelInterface::MAIN_REQUEST);
    }
}
