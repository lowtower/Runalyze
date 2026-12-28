<?php

declare(strict_types=1);

namespace App\Services\Import\Converter;

use App\Services\Import\Exception\InstallationSpecificException;
use App\Services\Import\Exception\ParserException;
use App\Services\Import\Exception\UnexpectedContentException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class TtbinConverter extends AbstractShellBasedFileTypeConverter
{
    public function __construct(
        #[Autowire(param: 'app.ttbin_path')]
        private readonly string $pathToConverter
    ) {}

    /**
     * @throws InstallationSpecificException if ttbincnv is not installed
     * @throws ParserException if the file cannot be converted
     */
    public function convertFile(string $inputFile): string
    {
        if (! is_executable($this->pathToConverter)) {
            throw new InstallationSpecificException(sprintf(
                'The converter "%s" for *.ttbin files is not installed. See docs/lamp-installation.md.',
                $this->pathToConverter
            ));
        }

        return parent::convertFile($inputFile);
    }

    public function getConvertibleFileExtension(): string
    {
        return 'ttbin';
    }

    public function getConvertedFileName(string $inputFile): string
    {
        return $inputFile . '.tcx';
    }

    protected function buildCommand(string $inputFile, string $outputFile): string
    {
        return sprintf(
            '%s -t -E < %s > %s',
            escapeshellarg($this->pathToConverter),
            escapeshellarg($inputFile),
            escapeshellarg($outputFile)
        );
    }

    /**
     * @throws InstallationSpecificException if ttbincnv cannot be executed
     * @throws UnexpectedContentException if the output is not XML
     */
    protected function checkFirstLineOfOutput(string $firstLine): void
    {
        if (str_contains($firstLine, 'ttbincnv')) {
            $message = 'Executing ttbincnv did not work: ' . $firstLine;
            $message .= PHP_EOL . PHP_EOL . 'Build it again for your system, see docs/lamp-installation.md.';

            throw new InstallationSpecificException($message);
        }

        if (! str_starts_with($firstLine, '<')) {
            throw new UnexpectedContentException('Parsing your *.ttbin-file failed: ' . $firstLine);
        }
    }
}
