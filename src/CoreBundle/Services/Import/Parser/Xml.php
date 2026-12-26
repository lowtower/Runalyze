<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import\Parser;

use Runalyze\Bundle\CoreBundle\Services\Import\Exception\UnsupportedFileException;

final class Xml extends AbstractMultipleParserWithSubParser implements FileContentAwareParserInterface
{
    use FileContentAwareParserTrait;

    public function parse(): void
    {
        if ($this->isPolarFile()) {
            $this->useSubParser(new XmlPolar());
        } elseif ($this->isSuuntoFile()) {
            $this->useSubParser(new XmlSuunto());
        } elseif ($this->isRunningAheadFile()) {
            throw new UnsupportedFileException('Support for xml-files from RunningAHEAD has been dropped.');
        } else {
            throw new UnsupportedFileException();
        }
    }

    private function isRunningAheadFile(): bool
    {
        return str_contains($this->FileContent, '<RunningAHEADLog');
    }

    private function isSuuntoFile(): bool
    {
        return str_contains($this->FileContent, '<header>');
    }

    private function isPolarFile(): bool
    {
        return str_contains($this->FileContent, '<polar-exercise-data');
    }
}
