<?php

namespace Runalyze\Bundle\CoreBundle\Services\Import\Parser;

use Runalyze\Bundle\CoreBundle\Services\Import\Data\ActivityDataContainer;

abstract class AbstractMultipleParser implements ParserInterface
{
    /**
     * @var ActivityDataContainer[]
     */
    protected array $Container = [];

    public function getNumberOfActivities(): int
    {
        return count($this->Container);
    }

    public function getActivityDataContainer(int $index = 0): ActivityDataContainer
    {
        return $this->Container[$index];
    }
}
