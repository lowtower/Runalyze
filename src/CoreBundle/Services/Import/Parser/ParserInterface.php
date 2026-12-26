<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import\Parser;

use Runalyze\Bundle\CoreBundle\Services\Import\Data\ActivityDataContainer;

interface ParserInterface
{
    public function parse(): void;

    public function getNumberOfActivities(): int;

    public function getActivityDataContainer(int $index = 0): ActivityDataContainer;
}
