<?php

declare(strict_types=1);

namespace App\Services\Import\Parser;

interface PauseDetectionCapableParserInterface
{
    public function activatePauseDetection(bool $flag = true): void;
}
