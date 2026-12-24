<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Security\TwoFactor;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Security\TwoFactor\RecoveryCodes;

#[Group('default')]
final class RecoveryCodesTest extends TestCase
{
    public function testGeneratesDifferentReadableCodes(): void
    {
        $codes = RecoveryCodes::generate();

        $this->assertCount(10, array_unique($codes));
        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/\A[a-hjkmnp-z2-9]{4}(-[a-hjkmnp-z2-9]{4}){3}\z/', $code);
        }
    }

    #[TestWith(['abcdefgh23456789'])]
    #[TestWith(['ABCD-EFGH-2345-6789'])]
    #[TestWith([' abcd efgh 2345 6789 '])]
    public function testNotationDoesNotChangeTheHash(string $code): void
    {
        $this->assertSame(RecoveryCodes::hash('abcd-efgh-2345-6789'), RecoveryCodes::hash($code));
    }

    public function testHashesDoNotContainTheCodes(): void
    {
        $this->assertSame(
            [hash('sha256', 'abcdefgh'), hash('sha256', '23456789')],
            RecoveryCodes::hashAll(['abcd-efgh', '2345-6789'])
        );
    }
}
