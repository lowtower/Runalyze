<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import\Parser;

interface FileNameAwareParserInterface extends ParserInterface
{
    public function setFileName(string $file): void;
}
