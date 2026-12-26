<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import\Parser;

use Runalyze\Bundle\CoreBundle\Services\Import\Exception\UnsupportedFileException;

final class Csv extends AbstractMultipleParserWithSubParser implements FileContentAwareParserInterface
{
    use FileContentAwareParserTrait;

    public function parse(): void
    {
        if ($this->isEpsonFile()) {
            $this->useSubParser(new CsvEpson());
        } elseif ($this->isWahooFile()) {
            $this->useSubParser(new CsvWahoo());
        } else {
            throw new UnsupportedFileException();
        }
    }

    private function isEpsonFile(): bool
    {
        return str_contains($this->FileContent, '[[Training]]');
    }

    private function isWahooFile(): bool
    {
        return str_contains($this->FileContent, 'File created by Wahoo Fitness iPhone App');
    }
}
