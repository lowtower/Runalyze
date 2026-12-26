<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import\Parser;

use Runalyze\Bundle\CoreBundle\Services\Import\Exception\UnsupportedFileException;

final class Slf extends AbstractMultipleParserWithSubParser implements FileContentAwareParserInterface
{
    use FileContentAwareParserTrait;

    public function parse(): void
    {
        if ($this->isSlf3()) {
            $this->useSubParser(new Slf3());
        } elseif ($this->isSlf4()) {
            $this->useSubParser(new Slf4());
        } else {
            throw new UnsupportedFileException();
        }
    }

    private function isSlf3(): bool
    {
        return str_contains($this->FileContent, '<LogEntries');
    }

    private function isSlf4(): bool
    {
        return str_contains($this->FileContent, '<Entries');
    }
}
