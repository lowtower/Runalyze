<?php

namespace Runalyze\Bundle\CoreBundle\Services\Import\Converter;

final class KmzConverter extends ZipConverter
{
    public function __construct(ExtractionLimit $extractionLimit = new ExtractionLimit())
    {
        parent::__construct(['kml'], $extractionLimit);
    }

    public function getConvertibleFileExtension(): string
    {
        return 'kmz';
    }

    protected function isFileExtensionAllowed($extension): bool
    {
        return mb_strtolower($extension) === 'kml';
    }
}
