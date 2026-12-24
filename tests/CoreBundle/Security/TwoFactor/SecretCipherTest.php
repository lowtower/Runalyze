<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Security\TwoFactor;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Security\TwoFactor\SecretCipher;

#[Group('default')]
final class SecretCipherTest extends TestCase
{
    private const string SECRET = 'GEZDGNBVGY3TQOJQ';

    public function testEncryptedSecretCanBeReadAgainWithTheSameApplicationSecret(): void
    {
        $encrypted = new SecretCipher('application-secret')->encrypt(self::SECRET, 1);

        $this->assertStringNotContainsString(self::SECRET, (string) base64_decode($encrypted, true));
        $this->assertSame(self::SECRET, new SecretCipher('application-secret')->decrypt($encrypted, 1));
    }

    public function testSameSecretIsEncryptedDifferentlyEachTime(): void
    {
        $cipher = new SecretCipher('application-secret');

        $this->assertNotSame($cipher->encrypt(self::SECRET, 1), $cipher->encrypt(self::SECRET, 1));
    }

    public function testSecretOfAnotherAccountCannotBeRead(): void
    {
        $cipher = new SecretCipher('application-secret');

        $this->assertNull($cipher->decrypt($cipher->encrypt(self::SECRET, 1), 2));
    }

    public function testSecretCannotBeReadAfterChangingTheApplicationSecret(): void
    {
        $encrypted = new SecretCipher('application-secret')->encrypt(self::SECRET, 1);

        $this->assertNull(new SecretCipher('another-secret')->decrypt($encrypted, 1));
    }

    #[TestWith([''])]
    #[TestWith(['not base64!'])]
    #[TestWith(['c2hvcnQ='])]
    public function testDamagedValueCannotBeRead(string $damaged): void
    {
        $this->assertNull(new SecretCipher('application-secret')->decrypt($damaged, 1));
    }
}
