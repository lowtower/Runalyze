<?php

declare(strict_types=1);

namespace App\Tests\Security\TwoFactor;

use App\Entity\Account;
use App\Security\TwoFactor\TwoFactorManager;
use OTPHP\TOTP;
use Symfony\Component\Clock\MockClock;

trait EnablesTwoFactorTrait
{
    private const string TWO_FACTOR_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    /**
     * @return list<string> the recovery codes
     */
    private function enableTwoFactor(Account $account): array
    {
        $recoveryCodes = $this->twoFactorManager()
            ->enable($account, self::TWO_FACTOR_SECRET, $this->currentCode());
        $this->assertNotNull($recoveryCodes);
        $this->waitForNextCode();

        return $recoveryCodes;
    }

    private function twoFactorManager(): TwoFactorManager
    {
        return self::getContainer()->get(TwoFactorManager::class);
    }

    /**
     * @param non-empty-string $secret
     */
    private function currentCode(string $secret = self::TWO_FACTOR_SECRET): string
    {
        return TOTP::createFromSecret($secret, $this->totpClock())->now();
    }

    private function waitForNextCode(): void
    {
        $this->totpClock()
            ->sleep(30);
    }

    private function totpClock(): MockClock
    {
        return self::getContainer()->get(MockClock::class);
    }
}
