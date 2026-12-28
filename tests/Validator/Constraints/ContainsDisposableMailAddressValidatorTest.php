<?php

declare(strict_types=1);

namespace App\Tests\Validator\Constraints;

use App\Services\DisposableDomainProvider;
use App\Validator\Constraints\ContainsDisposableMailAddress;
use App\Validator\Constraints\ContainsDisposableMailAddressValidator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * @extends ConstraintValidatorTestCase<ContainsDisposableMailAddressValidator>
 */
final class ContainsDisposableMailAddressValidatorTest extends ConstraintValidatorTestCase
{
    private DisposableDomainProvider $disposableDomainProvider;

    protected function setUp(): void
    {
        $this->disposableDomainProvider = new DisposableDomainProvider('/tmp');

        parent::setUp();
    }

    protected function createValidator(): ContainsDisposableMailAddressValidator
    {
        return new ContainsDisposableMailAddressValidator($this->disposableDomainProvider);
    }

    #[Test]
    public function testAcceptsValidEmail(): void
    {
        $this->validate('user@gmail.com', new ContainsDisposableMailAddress());
        $this->assertNoViolation();
    }

    #[TestWith(['test@mailinator.com'])]
    #[TestWith(['TEST@MAILINATOR.COM'])]
    #[TestWith([' test@mailinator.com '])]
    public function testRejectsDisposableEmail(string $email): void
    {
        $this->validate($email, new ContainsDisposableMailAddress());

        $this->buildViolation('Disposable email addresses are not permitted: "{{ value }}"')
            ->setParameter('{{ value }}', $email)
            ->assertRaised();
    }
}
