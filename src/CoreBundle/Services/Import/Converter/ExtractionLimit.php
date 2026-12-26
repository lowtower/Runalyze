<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import\Converter;

use Runalyze\Bundle\CoreBundle\Services\Import\Exception\UnsupportedFileException;

/**
 * Limits the files and bytes that all archives of one upload may extract, including nested archives.
 */
final class ExtractionLimit
{
    private int $remainingFiles;

    private int $remainingBytes;

    public function __construct(
        private readonly int $maxFiles = 10_000,
        private readonly int $maxBytes = 1_073_741_824
    ) {
        $this->reset();
    }

    public function reset(): void
    {
        $this->remainingFiles = $this->maxFiles;
        $this->remainingBytes = $this->maxBytes;
    }

    /**
     * @throws UnsupportedFileException if the archives contain too many files
     */
    public function addFile(): void
    {
        if (--$this->remainingFiles < 0) {
            throw new UnsupportedFileException('The archive contains too many files.');
        }
    }

    /**
     * @throws UnsupportedFileException if the extracted files are too large
     */
    public function addBytes(int $bytes): void
    {
        $this->remainingBytes -= $bytes;

        if ($this->remainingBytes < 0) {
            throw new UnsupportedFileException('The extracted archive is too large.');
        }
    }
}
