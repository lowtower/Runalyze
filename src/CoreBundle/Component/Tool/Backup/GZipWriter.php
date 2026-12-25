<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Tool\Backup;

final class GZipWriter
{
    /**
     * @var ?resource
     */
    private $resource;

    /**
     * @throws \RuntimeException
     */
    public function __construct(string $fileName)
    {
        $resource = gzopen($fileName, 'wb');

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
