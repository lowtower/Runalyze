<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;

use Helper;
use Runalyze\Activity\ValueInterface;

/**
 * Boxed value for classes implementing Runalyze\Activity\ValueInterface
 *
 * @author Hannes Christiansen
 */
class ValueBox extends AbstractBox
{
    public function __construct(ValueInterface $Value, string $icon = '', string $glossary = '')
    {
        parent::__construct(
            Helper::Unknown($Value->string(false), '-'),
            $Value->unit(),
            $Value->label(),
            $icon,
            $glossary
        );
    }
}
