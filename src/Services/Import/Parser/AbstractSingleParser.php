<?php

declare(strict_types=1);

namespace App\Services\Import\Parser;

use App\Services\Import\Data\ActivityDataContainer;

abstract class AbstractSingleParser implements ParserInterface
{
    protected ActivityDataContainer $Container;

    public function __construct()
    {
        $this->Container = new ActivityDataContainer();
    }

    public function getNumberOfActivities(): int
    {
        return 1;
    }

    public function getActivityDataContainer(int $index = 0): ActivityDataContainer
    {
        return $this->Container;
    }
}
