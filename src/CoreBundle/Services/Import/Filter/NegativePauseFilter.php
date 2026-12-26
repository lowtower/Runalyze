<?php

namespace Runalyze\Bundle\CoreBundle\Services\Import\Filter;

use Runalyze\Bundle\CoreBundle\Services\Import\Data\ActivityDataContainer;
use Runalyze\Bundle\CoreBundle\Services\Import\Exception\InvalidDataException;

final class NegativePauseFilter extends AbstractFilter
{
    public function filter(ActivityDataContainer $container, bool $strict = false): void
    {
        foreach ($container->Pauses->getElements() as $key => $pause) {
            if ($pause->getDuration() <= 0) {
                if ($strict) {
                    throw new InvalidDataException('Pause with negative duration detected.');
                }

                $container->Pauses->offsetUnset($key);
                $this->logger->warning(sprintf('Pause #%u with negative duration of %ds removed.', $key, $pause->getDuration()));
            }
        }

        $container->Pauses->rebase();
    }
}
