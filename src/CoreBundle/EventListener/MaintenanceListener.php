<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\EventListener;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Twig\Environment;

class MaintenanceListener
{
    public function __construct(
        private readonly Environment $twig,
        #[Autowire(param: 'kernel.environment')]
        private readonly string $environment,
        #[Autowire(param: 'app.maintenance')]
        private readonly bool $maintenance = false
    ) {}

    #[AsEventListener(event: 'kernel.request')]
    public function onKernelRequest(RequestEvent $event): void
    {
        $debug = in_array($this->environment, ['test', 'dev'], true);
        $request = $event->getRequest();
        $routes = ['update', 'install', 'install_start', 'install_finish', 'update_start', 'admin'];

        if ($this->maintenance && ! $debug && ! in_array($request->attributes->get('_route'), $routes, true)) {
            $content = $this->twig->render('maintenance.html.twig');
            $event->setResponse(new Response($content, Response::HTTP_SERVICE_UNAVAILABLE));
            $event->stopPropagation();
        }
    }
}
