<?php

declare(strict_types=1);

namespace Runalyze\Profile\Mapping;

abstract class AbstractMapping implements ToInternalMappingInterface
{
    /**
     * @var int[]|string[]
     */
    protected $Mapping = [];

    public function __construct()
    {
        $this->Mapping = $this->getMapping();
    }

    /**
     * @param int|string $value
     * @return int|string
     */
    public function toInternal($value)
    {
        return $this->Mapping[$value] ?? $this->internalDefault();
    }

    /**
     * @return array<int|string, int|string>
     */
    abstract protected function getMapping();

    /**
     * @return int|string
     */
    abstract protected function internalDefault();
}
