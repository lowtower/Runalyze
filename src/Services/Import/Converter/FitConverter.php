<?php

declare(strict_types=1);

namespace App\Services\Import\Converter;

use App\Services\Import\Exception\InstallationSpecificException;
use App\Services\Import\Exception\ParserException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class FitConverter extends AbstractShellBasedFileTypeConverter
{
    private readonly string $pathToFitDecoder;

    public function __construct(
        #[Autowire(param: 'app.fit_decoder_path')]
        string $pathToFitDecoder
    ) {
        // An empty path selected the former Perl reader. Use the default Go decoder.
        $this->pathToFitDecoder = $pathToFitDecoder !== '' ? $pathToFitDecoder : '/usr/local/bin/fit-decoder';
    }

    /**
     * @throws InstallationSpecificException if the FIT decoder is not installed
     * @throws ParserException if the file cannot be converted
     */
    public function convertFile(string $inputFile): string
    {
        if (! is_executable($this->pathToFitDecoder)) {
            throw new InstallationSpecificException(sprintf(
                'The FIT decoder "%s" is not installed. See https://github.com/lowtower/Runalyze/wiki/Troubleshooting#an-import-fails-or-data-is-missing',
                $this->pathToFitDecoder
            ));
        }

        return parent::convertFile($inputFile);
    }

    public function getConvertibleFileExtension(): string
    {
        return 'fit';
    }

    public function getConvertedFileName(string $inputFile): string
    {
        return $inputFile . 'temp';
    }

    protected function buildCommand(string $inputFile, string $outputFile): string
    {
        return sprintf(
            '%s %s 1>%s',
            escapeshellarg($this->pathToFitDecoder),
            escapeshellarg($inputFile),
            escapeshellarg($outputFile)
        );
    }

    /**
     * @throws ParserException
     */
    protected function checkFirstLineOfOutput(string $firstLine): void
    {
        if (trim($firstLine) !== 'SUCCESS') {
            throw new ParserException('Reading *.fit-file failed. First line was "' . $firstLine . '".');
        }
    }
}
