<?php

declare(strict_types=1);

namespace App\Services\Import\Filter;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

abstract class AbstractFilter implements FilterInterface
{
    public function __construct(
        protected readonly LoggerInterface $logger = new NullLogger()
    ) {}
}
