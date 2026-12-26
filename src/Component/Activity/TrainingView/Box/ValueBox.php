<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Box;

use App\Component\Activity\Value\ValueInterface;

/**
 * Boxed value for classes implementing App\Component\Activity\Value\ValueInterface
 *
 * @author Hannes Christiansen
 */
class ValueBox extends AbstractBox
{
    public function __construct(ValueInterface $Value, string $icon = '', string $glossary = '')
    {
        parent::__construct(
            self::valueOrDash($Value->string(false)),
            $Value->unit(),
            $Value->label(),
            $icon,
            $glossary
        );
    }
}
