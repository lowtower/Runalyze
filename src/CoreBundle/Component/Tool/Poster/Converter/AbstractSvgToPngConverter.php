<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Tool\Poster\Converter;

abstract class AbstractSvgToPngConverter
{
    /**
     * @var list<string>
     */
    protected array $Parameter = [];

    protected string $Command;

    /**
     * @param int|string $height [px]
     */
    abstract public function setHeight($height): void;

    /**
     * @param int|string $width [px]
     */
    abstract public function setWidth($width): void;

    /**
     * @param string $source absolute path to source file
     * @param string $target absolute path to target file
     * @return int exit code
     */
    abstract public function callConverter(string $source, string $target): int;
}
