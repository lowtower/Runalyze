<?php

declare(strict_types=1);

namespace App\Validator\Constraints;

use Attribute;
use Symfony\Component\Validator\Constraint;

#[Attribute]
class IsValidTimezone extends Constraint
{
    public string $message = 'Invalid timezone: "{{ value }}"';
}
