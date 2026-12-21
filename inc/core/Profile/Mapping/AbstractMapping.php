<?php

namespace Runalyze\Profile\Mapping;

abstract class AbstractMapping implements ToInternalMappingInterface, ToExternalMappingInterface
{
    /**
     * @var int[]|string[]
     */
    protected $Mapping = [];

    /**
     * @var int[]|string[]
     */
    protected $FlippedMapping = [];

    public function __construct()
    {
        $this->Mapping = $this->getMapping();
        $this->FlippedMapping = $this->getFlippedMapping();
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
     * @param int|string $value
     * @return int|string
     */
    public function toExternal($value)
    {
        return $this->FlippedMapping[$value] ?? $this->externalDefault();
    }

    /**
     * The most import mapping of each profile must be backward
     * as far as possible to enable flipping of the mapping.
     * @return array<int|string, int|string>
     */
    abstract protected function getMapping();

    /**
     * @return array<int|string, int|string>
     */
    protected function getFlippedMapping()
    {
        return array_flip($this->Mapping);
    }

    /**
     * @return int|string
     */
    abstract protected function internalDefault();

    /**
     * @return int|string
     */
    abstract protected function externalDefault();
}
