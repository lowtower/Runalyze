<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import\Parser;

interface FileContentAwareParserInterface extends ParserInterface
{
    public function setFileContent(string $content): void;
}
