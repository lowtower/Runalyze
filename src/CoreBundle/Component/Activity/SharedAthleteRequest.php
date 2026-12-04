<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use Closure;
use SessionAccountHandler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final readonly class SharedAthleteRequest
{
    public function __construct(
        private RequestStack $requestStack
    ) {}

    /**
     * The owner applies only while this request is current and its response is rendering.
     *
     * @template T
     * @param Closure(): T $render
     * @return T
     */
    public function render(Request $request, int $accountId, Closure $render): mixed
    {
        return SessionAccountHandler::withAccountIdResolver(
            fn (): ?int => $this->requestStack->getCurrentRequest() === $request ? $accountId : null,
            $render
        );
    }
}
