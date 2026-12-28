<?php

declare(strict_types=1);

namespace App\Component\Tool\Backup;

final class GZipWriter
{
    /**
     * Level 4 needs less than half the time of the default level 6, while backups are only about 5 % larger.
     */
    private const string WRITE_MODE = 'wb4';

    /**
     * @var ?resource
     */
    private $resource;

    /**
     * @throws \RuntimeException
     */
    public function __construct(string $fileName)
    {
        $resource = gzopen($fileName, self::WRITE_MODE);

        if ($resource === false) {
            throw new \RuntimeException('The file "' . $fileName . '" couldn\'t be opened for writing.');
        }

        $this->resource = $resource;
    }

    public function __destruct()
    {
        $this->finish();
    }

    public function addToFile(string $string): void
    {
        if ($this->resource !== null) {
            gzwrite($this->resource, $string);
        }
    }

    public function finish(): void
    {
        if ($this->resource !== null) {
            gzclose($this->resource);
            $this->resource = null;
        }
    }
}
