<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Validator\Constraints;

use Runalyze\Bundle\CoreBundle\Component\Account\TimezoneIds;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

class IsValidTimezoneValidator extends ConstraintValidator
{
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (! is_int($value) || ! isset(TimezoneIds::NAMES[$value])) {
            if (! $constraint instanceof IsValidTimezone) {
                throw new \InvalidArgumentException('Expected constraint of type IsValidTimezone.');
            }

            $this->context->buildViolation($constraint->message)
                ->setParameter('{{ value }}', (string) $value)
                ->addViolation();
        }
    }
}
