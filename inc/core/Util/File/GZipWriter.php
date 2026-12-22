<?php

/**
 * This file contains class::GZipWriter
 * @package Runalyze\Util\File
 */

namespace Runalyze\Util\File;

/**
 * Class for writing big gzipped files
 *
 * @author Hannes Christiansen
 * @package Runalyze\Util\File
 */
class GZipWriter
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
        $resource = gzopen($fileName, 'wb');

        if ($resource === false) {
            throw new \RuntimeException('The file "' . $fileName . '" couldn\'t be opened for writing.');
        }

        $this->Resource = $resource;
    }

    /**
     * Destructor
     */
    public function __destruct()
    {
        $this->finish();
    }

    /**
     * Add string to file
     */
    public function addToFile(string $string): void
    {
        if ($this->Resource !== null) {
            gzwrite($this->Resource, $string);
        }
    }

    /**
     * Finish: close file
     */
    public function finish(): void
    {
        if ($this->Resource !== null) {
            gzclose($this->Resource);
            $this->Resource = null;
        }
    }
}
