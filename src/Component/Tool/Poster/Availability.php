<?php

namespace App\Component\Tool\Poster;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Twig\Attribute\AsTwigFunction;

class Availability
{
    /**
     * @param string $RsvgPath absolute path of rsvg[-convert]
     * @param string $Python3Path absolute path of Python3
     */
    public function __construct(
        #[Autowire(param: 'app.rsvg_path')]
        protected string $RsvgPath,
        #[Autowire(param: 'app.python3_path')]
        protected string $Python3Path
    ) {}

    #[AsTwigFunction(name: 'poster_available')]
    public function isAvailable(): bool
    {
        return $this->isPythonAvailable() && $this->isRsvgConverterAvailable();
    }

    protected function isRsvgConverterAvailable(): bool
    {
        return new Filesystem()->exists($this->RsvgPath);
    }

    protected function isPythonAvailable(): bool
    {
        return new Filesystem()->exists($this->Python3Path);
    }
}
