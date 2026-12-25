<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter;

class Boolean extends Parameter
{
    public function valueAsString(): string
    {
        return $this->value() ? 'true' : 'false';
    }
}
