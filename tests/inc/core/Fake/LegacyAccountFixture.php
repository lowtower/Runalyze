<?php

declare(strict_types=1);

namespace Runalyze\Tests\Fake;

use Closure;
use ReflectionProperty;
use SessionAccountHandler;

/**
 * Temporary account identity for tests of legacy state-dependent code.
 */
final class LegacyAccountFixture
{
    /**
     * @template T
     * @param Closure(): T $callback
     * @return T
     */
    public static function runWithId(int $accountId, Closure $callback): mixed
    {
        /** @var array<string, mixed> $previousAccount */
        $previousAccount = new ReflectionProperty(SessionAccountHandler::class, 'Account')->getValue();
        $account = $previousAccount;
        $account['id'] = $accountId;
        SessionAccountHandler::setAccount($account);

        try {
            return $callback();
        } finally {
            SessionAccountHandler::setAccount($previousAccount);
        }
    }
}
