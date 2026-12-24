<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Security\TwoFactor;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Security\TwoFactor\TotpAuthenticator;
use Symfony\Component\Clock\MockClock;

#[Group('default')]
final class TotpAuthenticatorTest extends TestCase
{
    private const string RFC_6238_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    #[TestWith([59, '287082', 1])]
    #[TestWith([1111111109, '081804', 37037036])]
    #[TestWith([1234567890, '005924', 41152263])]
    #[TestWith([2000000000, '279037', 66666666])]
    public function testCodesOfRfc6238AreAccepted(int $timestamp, string $code, int $expectedTimestep): void
    {
        $this->assertSame($expectedTimestep, $this->authenticatorAt($timestamp)->findTimestep(self::RFC_6238_SECRET, $code));
    }

    #[TestWith([-60, false])]
    #[TestWith([-30, true])]
    #[TestWith([30, true])]
    #[TestWith([60, false])]
    public function testOnlyCodesOfAdjacentTimestepsAreAccepted(int $clockDifference, bool $accepted): void
    {
        $timestep = $this->authenticatorAt(1234567890 + $clockDifference)->findTimestep(self::RFC_6238_SECRET, '005924');

        $this->assertSame($accepted ? 41152263 : null, $timestep);
    }

    #[TestWith([self::RFC_6238_SECRET, ''])]
    #[TestWith([self::RFC_6238_SECRET, '5924'])]
    #[TestWith([self::RFC_6238_SECRET, '000000'])]
    #[TestWith(['', '005924'])]
    public function testInvalidCodesAreRejected(string $secret, string $code): void
    {
        $this->assertNull($this->authenticatorAt(1234567890)->findTimestep($secret, $code));
    }

    public function testGeneratedSecretsAreRandomAndHave160Bits(): void
    {
        $authenticator = $this->authenticatorAt(1234567890);
        $secret = $authenticator->generateSecret();

        $this->assertMatchesRegularExpression('/\A[A-Z2-7]{32}\z/', $secret);
        $this->assertNotSame($secret, $authenticator->generateSecret());
    }

    public function testProvisioningUriNamesTheApplicationAndTheAccount(): void
    {
        $uri = $this->authenticatorAt(1234567890)->getProvisioningUri(self::RFC_6238_SECRET, 'runner');

        $this->assertStringStartsWith('otpauth://totp/Runalyze%3Arunner?', $uri);
        $this->assertStringContainsString('secret=' . self::RFC_6238_SECRET, $uri);
        $this->assertStringContainsString('issuer=Runalyze', $uri);
    }

    #[TestWith(['', 'runner'])]
    #[TestWith([self::RFC_6238_SECRET, ''])]
    public function testProvisioningUriRequiresSecretAndUsername(string $secret, string $username): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->authenticatorAt(1234567890)->getProvisioningUri($secret, $username);
    }

    private function authenticatorAt(int $timestamp): TotpAuthenticator
    {
        return new TotpAuthenticator(new MockClock('@' . $timestamp));
    }
}
