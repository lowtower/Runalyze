<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import\Filter;

use Runalyze\Bundle\CoreBundle\Services\Import\Data\ActivityDataContainer;
use Runalyze\Bundle\CoreBundle\Services\Import\Exception\InvalidDataException;

interface FilterInterface
{
    /**
     * @param bool $strict throw an exception instead of fixing the data
     * @throws InvalidDataException if the data is invalid and cannot be fixed
     */
    public function filter(ActivityDataContainer $container, bool $strict = false): void;
}
