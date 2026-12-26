<?php

declare(strict_types=1);

namespace App\Tests\Validator\Constraints;

use App\Validator\Constraints\ContainsDisposableMailAddress;
use App\Validator\Constraints\ContainsDisposableMailAddressValidator;
use PHPUnit\Framework\TestCase;

final class ContainsDisposableMailAddressTest extends TestCase
{
    public function testDefaultMessageContainsValuePlaceholder(): void
    {
        $constraint = new ContainsDisposableMailAddress();

        $this->assertStringContainsString('{{ value }}', $constraint->message);
    }

    public function testValidatedByFollowsNamingConvention(): void
    {
        $constraint = new ContainsDisposableMailAddress();

        $this->assertSame(
            ContainsDisposableMailAddressValidator::class,
            $constraint->validatedBy()
        );
    }
}
