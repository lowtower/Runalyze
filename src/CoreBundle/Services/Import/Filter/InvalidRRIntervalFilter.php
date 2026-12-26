<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import\Filter;

use Runalyze\Bundle\CoreBundle\Services\Import\Data\ActivityDataContainer;
use Runalyze\Bundle\CoreBundle\Services\Import\Exception\InvalidDataException;

final class InvalidRRIntervalFilter extends AbstractFilter
{
    public function filter(ActivityDataContainer $container, bool $strict = false): void
    {
        $originalLength = count($container->RRIntervals);
        $container->RRIntervals = array_values(array_filter($container->RRIntervals));
        $filteredLength = count($container->RRIntervals);

        if ($filteredLength !== $originalLength) {
            if ($strict) {
                throw new InvalidDataException('Invalid r-r intervals detected.');
            }

            $this->logger->warning(sprintf('%u invalid r-r intervals removed.', $originalLength - $filteredLength));
        }
    }
}
