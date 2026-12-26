<?php

declare(strict_types=1);

namespace App\Services\Import\Parser;

interface FileNameAwareParserInterface extends ParserInterface
{
    public function setFileName(string $file): void;
}
