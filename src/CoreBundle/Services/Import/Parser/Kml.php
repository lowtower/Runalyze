<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import\Parser;

use Runalyze\Bundle\CoreBundle\Services\Import\Exception\UnsupportedFileException;

final class Kml extends AbstractMultipleParserWithSubParser implements FileContentAwareParserInterface
{
    use FileContentAwareParserTrait;

    public function parse(): void
    {
        if ($this->isTomTomFile()) {
            $this->useSubParser(new KmlExtended());
        } elseif ($this->isNamespacedFile()) {
            $this->useSubParser(new KmlGoogle('kml'));
        } elseif ($this->isDefaultFile()) {
            $this->useSubParser(new KmlGoogle());
        } else {
            throw new UnsupportedFileException('Kml file is not from TomTom or Google or does not contain any coordinates.');
        }
    }

    private function isTomTomFile(): bool
    {
        return str_contains($this->FileContent, '<gx:Track');
    }

    private function isNamespacedFile(): bool
    {
        return str_contains($this->FileContent, '<kml:coordinates');
    }

    private function isDefaultFile(): bool
    {
        return str_contains($this->FileContent, '<coordinates');
    }
}
