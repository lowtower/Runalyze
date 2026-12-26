<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Browsers only run scripts that Runalyze serves itself. Other websites may only embed
 * routes with the EMBEDDABLE default.
 */
final readonly class SecurityHeadersListener
{
    public const string EMBEDDABLE = '_embeddable';

    private const string CONTENT_POLICY = "script-src 'self'; object-src 'none'; base-uri 'self'";

    #[AsEventListener(event: 'kernel.response')]
    public function onKernelResponse(ResponseEvent $event): void
    {
        if (! $event->isMainRequest()) {
            return;
        }

        $headers = $event->getResponse()->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');

        if (! $headers->has('Content-Security-Policy')) {
            $embeddable = $event->getRequest()->attributes->get(self::EMBEDDABLE) === true;
            $headers->set('Content-Security-Policy', self::CONTENT_POLICY . ($embeddable ? '' : "; frame-ancestors 'self'"));
        }
    }
}
