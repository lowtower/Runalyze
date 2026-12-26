<?php

declare(strict_types=1);

namespace App\Tests\Validator\Constraints;

use App\Validator\Constraints\IsValidTimezone;
use App\Validator\Constraints\IsValidTimezoneValidator;
use PHPUnit\Framework\TestCase;

final class IsValidTimezoneTest extends TestCase
{
    public function testDefaultMessageContainsValuePlaceholder(): void
    {
        $constraint = new IsValidTimezone();

        $this->assertStringContainsString('{{ value }}', $constraint->message);
    }

    public function testValidatedByFollowsNamingConvention(): void
    {
        $constraint = new IsValidTimezone();

        $this->assertSame(
            IsValidTimezoneValidator::class,
            $constraint->validatedBy()
        );
    }
}
