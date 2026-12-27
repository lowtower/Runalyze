<?php

namespace App\Component\Tool\Poster\Converter;

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

class RsvgConverter
{
    /**
     * @var list<string>
     */
    private array $parameters = [];

    /**
     * @param string $rsvgPath absolute path to rsvg[-convert]
     */
    public function __construct(
        private readonly string $rsvgPath
    ) {}

    /**
     * @param int|string $height [px]
     */
    public function setHeight(int|string $height): void
    {
        $this->parameters[] = '-h ' . (int) $height;
    }

    /**
     * @param int|string $width [px]
     */
    public function setWidth(int|string $width): void
    {
        $this->parameters[] = '-w ' . (int) $width;
    }

    /**
     * @param string $source absolute path to source file
     * @param string $target absolute path to target file
     * @return int exit code
     */
    public function callConverter(string $source, string $target): int
    {
        if (new Filesystem()->exists($source)) {
            $command = array_merge(
                [$this->rsvgPath, '-f', 'png'],
                $this->parameters,
                [$source, '-o', $target]
            );
            $builder = new Process($command);
            $builder->run();
            return $builder->getExitCode() ?? 1;
        }

        return 1;
    }
}
