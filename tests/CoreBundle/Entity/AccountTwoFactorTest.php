<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Entity;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\AccountTwoFactor;

#[Group('default')]
final class AccountTwoFactorTest extends TestCase
{
    public function testTimestepsCanOnlyBeUsedInAscendingOrder(): void
    {
        $twoFactor = $this->createTwoFactor(100, []);

        $this->assertFalse($twoFactor->useTimestep(100));
        $this->assertTrue($twoFactor->useTimestep(102));
        $this->assertFalse($twoFactor->useTimestep(101));
        $this->assertFalse($twoFactor->useTimestep(102));
        $this->assertTrue($twoFactor->useTimestep(103));
    }

    public function testRecoveryCodeCanBeUsedOnce(): void
    {
        $twoFactor = $this->createTwoFactor(100, ['first', 'second']);

        $this->assertFalse($twoFactor->useRecoveryCode('unknown'));
        $this->assertTrue($twoFactor->useRecoveryCode('first'));
        $this->assertFalse($twoFactor->useRecoveryCode('first'));
        $this->assertSame(1, $twoFactor->countRecoveryCodes());
    }

    public function testNewRecoveryCodesReplaceTheOldOnes(): void
    {
        $twoFactor = $this->createTwoFactor(100, ['old']);

        $twoFactor->replaceRecoveryCodes(['new']);

        $this->assertFalse($twoFactor->useRecoveryCode('old'));
        $this->assertTrue($twoFactor->useRecoveryCode('new'));
    }

    /**
     * @param list<string> $recoveryCodeHashes
     */
    private function createTwoFactor(int $lastUsedTimestep, array $recoveryCodeHashes): AccountTwoFactor
    {
        return new AccountTwoFactor(new Account(1), 'encrypted', $recoveryCodeHashes, $lastUsedTimestep, 1234567890);
    }
}
