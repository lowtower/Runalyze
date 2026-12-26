<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import\Exception;

use Throwable;

final class DamagedFileException extends ParserException
{
    public function __construct(Throwable $previous)
    {
        parent::__construct('The file is damaged or contains invalid values.', previous: $previous);
    }
}
