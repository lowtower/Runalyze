<?php

namespace App\Services\Import\Parser;

use App\Services\Import\Exception\ParserException;
use App\Services\Import\Exception\UnsupportedFileException;

final class Fit extends AbstractMultipleParser implements FileNameAwareParserInterface
{
    private string $fileName;

    private FitActivity $currentSubParser;

    public function __construct()
    {
        $this->currentSubParser = new FitActivity();
    }

    public function setFileName(string $file): void
    {
        $this->fileName = $file;
    }

    /**
     * @throws ParserException if the file cannot be opened
     * @throws UnsupportedFileException if the file is not the output of the FIT converter
     */
    public function parse(): void
    {
        $handle = @fopen($this->fileName, 'r');
        if ($handle === false) {
            throw new ParserException(sprintf('File "%s" can\'t be opened for reading.', $this->fileName));
        }

        try {
            $this->parseLines($handle);
        } finally {
            fclose($handle);
        }

        $this->finishCurrentSubParser();
    }

    /**
     * @param resource $handle
     * @throws UnsupportedFileException
     */
    private function parseLines($handle): void
    {
        $isFirstLine = true;
        while (($line = stream_get_line($handle, 4096, PHP_EOL)) !== false && ! feof($handle)) {
            if (! $isFirstLine) {
                $this->parseLine($line);
            } elseif (trim($line) !== 'SUCCESS') {
                throw new UnsupportedFileException('Reading *.fit-file failed. First line was "' . $line . '".');
            }

            $isFirstLine = false;
        }
    }

    private function parseLine(string $line): void
    {
        $container = $this->currentSubParser->getActivityDataContainer();
        if (str_ends_with($line, 'NAME=sport NUMBER=12') && ! $container->ContinuousData->isEmpty()) {
            $this->finishCurrentSubParser();

            $previousSubParser = $this->currentSubParser;
            $this->currentSubParser = new FitActivity();
            $this->currentSubParser->readSensorsForMultiSessionFrom($previousSubParser);
            $this->currentSubParser->readMetadataForMultiSessionFrom($container->Metadata);
        }

        $this->currentSubParser->parseLine($line);
    }

    private function finishCurrentSubParser(): void
    {
        $this->currentSubParser->finishParsing();
        $this->Container[] = $this->currentSubParser->getActivityDataContainer();
    }
}
