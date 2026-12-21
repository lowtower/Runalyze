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
    /**
     * Resource for file
     * @var ?resource
     */
    protected $Resource;

    /**
     * @throws \RuntimeException
     */
    public function __construct(string $fileName)
    {
        $resource = is_readable($fileName) ? gzopen($fileName, 'r') : false;

        if ($resource === false) {
            throw new \RuntimeException('The file "' . $fileName . '" couldn\'t be opened for reading.');
        }

        $this->Resource = $resource;
    }

    /**
     * Destructor
     */
    public function __destruct()
    {
        if ($this->isOpen()) {
            $this->close();
        }
    }

    /**
     * Read one line
     */
    public function readLine(): string|false
    {
        return gzgets($this->Resource);
    }

    /**
     * End of file?
     */
    public function eof(): bool
    {
        return gzeof($this->Resource);
    }

    /**
     * Is file open?
     */
    protected function isOpen(): bool
    {
        return $this->Resource !== null;
    }

    public function close(): void
    {
        gzclose($this->Resource);

        $this->Resource = null;
    }
}
