<?php

declare(strict_types=1);

namespace Runalyze\Parser\Activity\Common\Data\Merge;

interface MergerInterface
{
    public function merge(): void;
}
