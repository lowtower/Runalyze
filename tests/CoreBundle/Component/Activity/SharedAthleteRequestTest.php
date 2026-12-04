<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\SharedAthleteRequest;
use RuntimeException;
use SessionAccountHandler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class SharedAthleteRequestTest extends TestCase
{
    public function testAccountScopeFollowsTheCurrentRequestAndRestoresAfterAnException(): void
    {
        $visitorId = SessionAccountHandler::getId();
        $ownerId = $visitorId + 10;
        $outer = Request::create('/athlete/outer');
        $inner = Request::create('/athlete/inner');
        $stack = new RequestStack([$outer]);
        $shared = new SharedAthleteRequest($stack);
        $failure = new RuntimeException('Rendering failed');

        $accountId = $shared->render($outer, $ownerId, function () use ($stack, $inner, $shared, $failure, $visitorId): int {
            $stack->push($inner);
            try {
                $this->assertSame($visitorId, SessionAccountHandler::getId());

                try {
                    $shared->render($inner, $visitorId + 20, function () use ($failure, $visitorId): never {
                        $this->assertSame($visitorId + 20, SessionAccountHandler::getId());

                        throw $failure;
                    });
                } catch (RuntimeException $exception) {
                    $this->assertSame($failure, $exception);
                }

                $this->assertSame($visitorId, SessionAccountHandler::getId());
            } finally {
                $stack->pop();
            }

            return SessionAccountHandler::getId();
        });

        $this->assertSame($ownerId, $accountId);
        $this->assertSame($visitorId, SessionAccountHandler::getId());
    }
}
