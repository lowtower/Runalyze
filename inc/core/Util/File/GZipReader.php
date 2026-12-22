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
        $this->close();
    }

    /**
     * @throws \LogicException if the file has already been closed
     */
    public function readLine(): string|false
    {
        return gzgets($this->resource());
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
