<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import;

use Throwable;

interface LastExceptionAwareInterface
{
    public function getLastException(): ?Throwable;
}
