<?php

namespace Runalyze\Parser\Activity\Converter;

use Runalyze\Import\Exception\UnsupportedFileException;
use Runalyze\Parser\Common\FileTypeConverterInterface;

class ZipConverter implements FileTypeConverterInterface
{
    /**
     * @param array<int, string>|null $AcceptedFileExtensions
     */
    public function __construct(
        protected ?array $AcceptedFileExtensions = null,
        private readonly ExtractionLimit $extractionLimit = new ExtractionLimit()
    ) {}

    public function getConvertibleFileExtension(): string
    {
        return 'zip';
    }

    public function getConvertedFileName(string $inputFile): array
    {
        return $this->readArchive($inputFile, false);
    }

    public function convertFile(string $inputFile): array
    {
        return $this->readArchive($inputFile, true);
    }

    /**
     * @param string $inputFile
     * @param bool $extractFiles
     *
     * @return string[]
     * @throws UnsupportedFileException if the archive cannot be opened or exceeds the extraction limit
     */
    protected function readArchive($inputFile, $extractFiles): array
    {
        $archive = new \ZipArchive();

        $this->tryToOpenArchive($archive, $inputFile);

        $outputFileNames = array_map(fn (string $file): string => $inputFile . '.' . $file, $this->getFileNamesFrom($archive));

        try {
            if ($extractFiles) {
                foreach ($outputFileNames as $index => $outputFileName) {
                    $this->extractFile($archive, $index, $outputFileName);
                }
            }
        } catch (UnsupportedFileException $exception) {
            foreach ($outputFileNames as $outputFileName) {
                if (is_file($outputFileName)) {
                    unlink($outputFileName);
                }
            }

            throw $exception;
        } finally {
            $archive->close();
        }

        return array_values($outputFileNames);
    }

    /**
     * An entry that cannot be read, e.g. because it is encrypted, is not extracted.
     *
     * @throws UnsupportedFileException if the extraction limit is exceeded
     */
    private function extractFile(\ZipArchive $archive, int $index, string $outputFileName): void
    {
        $this->extractionLimit->addFile();

        $input = @$archive->getStreamIndex($index);
        if ($input === false) {
            return;
        }

        $output = @fopen($outputFileName, 'wb');
        if ($output === false) {
            fclose($input);

            return;
        }

        try {
            while (! feof($input)) {
                $content = @fread($input, 65536);
                if ($content === false || $content === '') {
                    break;
                }

                $this->extractionLimit->addBytes(strlen($content));
                fwrite($output, $content);
            }
        } finally {
            fclose($input);
            fclose($output);
        }
    }

    /**
     * @param string $inputFile
     * @throws UnsupportedFileException
     */
    protected function tryToOpenArchive(\ZipArchive $archive, $inputFile): void
    {
        if ($archive->open($inputFile) !== true) {
            throw new UnsupportedFileException("Can't open zip file.");
        }
    }

    /**
     * @return array<int, string> file names by their index in the archive
     */
    protected function getFileNamesFrom(\ZipArchive $archive): array
    {
        $files = [];

        for ($i = 0; $i < $archive->numFiles; ++$i) {
            $currentFile = (string) $archive->getNameIndex($i);
            $pathinfo = pathinfo($currentFile);

            if (
                is_array($pathinfo) && isset($pathinfo['dirname']) && isset($pathinfo['extension'])
                && $pathinfo['dirname'] == '.' && ! str_starts_with($currentFile, '.')
                && $this->isFileExtensionAllowed($pathinfo['extension'])
            ) {
                $files[$i] = $currentFile;
            }
        }

        return $files;
    }

    /**
     * @param string $extension
     */
    protected function isFileExtensionAllowed($extension): bool
    {
        if (is_array($this->AcceptedFileExtensions)) {
            return in_array(mb_strtolower($extension), $this->AcceptedFileExtensions);
        }

        return true;
    }
}
