<?php

declare(strict_types=1);

namespace App\Services\Import;

use Throwable;

interface LastExceptionAwareInterface
{
    public function getLastException(): ?Throwable;
}
