<?php

namespace Runalyze\Parser\Activity\Converter;

use Runalyze\Bundle\CoreBundle\Services\Import\Exception\InstallationSpecificException;
use Runalyze\Bundle\CoreBundle\Services\Import\Exception\UnexpectedContentException;
use Runalyze\Parser\Common\AbstractShellBasedFileTypeConverter;

class TtbinConverter extends AbstractShellBasedFileTypeConverter
{
    /**
     * @param string $PathToConverter
     */
    public function __construct(
        protected $PathToConverter
    ) {}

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
            escapeshellarg($this->PathToConverter),
            escapeshellarg($inputFile),
            escapeshellarg($outputFile)
        );
    }

    protected function checkFirstLineOfOutput(string $firstLine): void
    {
        if (str_contains($firstLine, 'ttbincnv')) {
            $message = 'Executing ttbincnv did not work: ' . $firstLine;
            $message .= PHP_EOL . PHP_EOL . 'You may need to compile ttbincnv for your environment.';

            throw new InstallationSpecificException($message);
        }

        if (! str_starts_with($firstLine, '<')) {
            throw new UnexpectedContentException('Parsing your *.ttbin-file failed: ' . $firstLine);
        }
    }
}
