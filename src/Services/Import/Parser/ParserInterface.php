<?php

declare(strict_types=1);

namespace App\Services\Import\Parser;

use App\Services\Import\Data\ActivityDataContainer;

interface ParserInterface
{
    public function parse(): void;

    public function getNumberOfActivities(): int;

    public function getActivityDataContainer(int $index = 0): ActivityDataContainer;
}
