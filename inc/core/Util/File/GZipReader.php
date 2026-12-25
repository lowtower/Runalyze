<?php

/**
 * This file contains class::GZipReader
 * @package Runalyze\Util\File
 */

namespace Runalyze\Util\File;

/**
 * Class for reading big gzipped files
 *
 * @author Hannes Christiansen
 * @package Runalyze\Util\File
 */
class GZipReader
{
    private const int MAX_LINE_LENGTH = 32 * 1024 * 1024;

    private const int MAX_COMPRESSION_RATIO = 100;

    private const int ALWAYS_ALLOWED_SIZE = 256 * 1024 * 1024;

    private const int CHUNK_SIZE = 64 * 1024;

    private readonly int $maximumSize;

    private int $readBytes = 0;

    /**
     * Resource for file
     * @var ?resource
     */
    protected $Resource;

    /**
     * @throws \RuntimeException
     */
    public function __construct(
        string $fileName,
        private readonly int $maximumLineLength = self::MAX_LINE_LENGTH,
        int $alwaysAllowedSize = self::ALWAYS_ALLOWED_SIZE
    ) {
        $resource = is_readable($fileName) ? gzopen($fileName, 'r') : false;

        if ($resource === false) {
            throw new \RuntimeException('The file "' . $fileName . '" couldn\'t be opened for reading.');
        }

        $this->Resource = $resource;
        $this->maximumSize = max($alwaysAllowedSize, self::MAX_COMPRESSION_RATIO * (int) filesize($fileName));
    }

    /**
     * Destructor
     */
    public function __destruct()
    {
        $this->close();
    }

    /**
     * @throws \LogicException if the file has already been closed
     * @throws \OverflowException if the line or the uncompressed content is too large
     */
    public function readLine(): string|false
    {
        $line = '';

        while (! str_ends_with($line, "\n") && ($chunk = gzgets($this->resource(), self::CHUNK_SIZE)) !== false) {
            $line .= $chunk;
            $this->readBytes += strlen($chunk);

            if (strlen($line) > $this->maximumLineLength || $this->readBytes > $this->maximumSize) {
                throw new \OverflowException('The uncompressed content of the file is too large.');
            }
        }

        return $line === '' ? false : $line;
    }

    /**
     * @throws \LogicException if the file has already been closed
     */
    public function eof(): bool
    {
        return gzeof($this->resource());
    }

    public function close(): void
    {
        if ($this->Resource !== null) {
            gzclose($this->Resource);
            $this->Resource = null;
        }
    }

    /**
     * @return resource
     * @throws \LogicException if the file has already been closed
     */
    private function resource()
    {
        return $this->Resource ?? throw new \LogicException('The file has already been closed.');
    }
}
