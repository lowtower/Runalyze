<?php

declare(strict_types=1);

namespace App\Services\Import\Converter;

interface FileTypeConverterInterface
{
    public function getConvertibleFileExtension(): string;

    /**
     * @return string|string[] name of output file(s)
     */
    public function convertFile(string $inputFile);
}
