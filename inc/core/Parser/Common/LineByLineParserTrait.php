<?php

namespace Runalyze\Parser\Common;

use Runalyze\Bundle\CoreBundle\Services\Import\Exception\ParserException;

trait LineByLineParserTrait
{
    protected string $FileName;

    public function setFileName(string $file): void
    {
        $this->FileName = $file;
    }

    public function parseFileLineByLine(): void
    {
        if (! method_exists($this, 'parseLine')) {
            throw new \RuntimeException('Line-by-line parser must implement parseLine($line)');
        }

        $handle = @fopen($this->FileName, 'r');

        if ($handle === false) {
            throw new ParserException(sprintf('File "%s" can\'t be opened for reading.', $this->FileName));
        }

        try {
            while (($line = stream_get_line($handle, 4096, PHP_EOL)) !== false && ! feof($handle)) {
                $this->parseLine($line);
            }
        } finally {
            fclose($handle);
        }
    }
}
