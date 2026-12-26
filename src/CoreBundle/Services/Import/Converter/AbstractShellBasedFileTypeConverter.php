<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import\Converter;

use Exception;
use Runalyze\Bundle\CoreBundle\Services\Import\Exception\ParserException;
use Runalyze\Bundle\CoreBundle\Services\Import\Exception\UnsupportedFileException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

abstract class AbstractShellBasedFileTypeConverter implements FileTypeConverterInterface
{
    abstract public function getConvertibleFileExtension(): string;

    abstract public function getConvertedFileName(string $inputFile): string;

    abstract protected function buildCommand(string $inputFile, string $outputFile): string;

    /**
     * @throws ParserException if the file cannot be converted
     */
    public function convertFile(string $inputFile): string
    {
        $outputFile = $this->getConvertedFileName($inputFile);

        $this->execute($this->buildCommand($inputFile, $outputFile), $outputFile);

        $this->readFirstLineOfOutputAndForwardToSubclass($outputFile);

        return $outputFile;
    }

    /**
     * @throws UnsupportedFileException if the conversion takes too long
     */
    private function execute(string $command, string $outputFile): void
    {
        // exec replaces the shell, so that a timeout stops the converter itself
        $process = Process::fromShellCommandline('exec ' . $command . ' 2>&1', timeout: $this->timeoutInSeconds());

        try {
            $process->run();
        } catch (ProcessTimedOutException $exception) {
            if (is_file($outputFile)) {
                unlink($outputFile);
            }

            throw new UnsupportedFileException('The conversion of the file took too long.', previous: $exception);
        }
    }

    protected function timeoutInSeconds(): float
    {
        return 60.0;
    }

    private function readFirstLineOfOutputAndForwardToSubclass(string $outputFile): void
    {
        $handle = @fopen($outputFile, 'r');

        if (! $handle) {
            throw new UnsupportedFileException(sprintf('Output file %s not found.', $outputFile));
        }

        try {
            $this->checkFirstLineOfOutput(
                (string) stream_get_line($handle, 4096, PHP_EOL)
            );
        } catch (Exception $exception) {
            unlink($outputFile);

            throw $exception;
        } finally {
            fclose($handle);
        }
    }

    abstract protected function checkFirstLineOfOutput(string $firstLine): void;
}
