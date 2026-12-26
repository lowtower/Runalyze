<?php

namespace App\Services\Import\Filter;

use App\Services\Import\Data\ActivityDataContainer;
use App\Services\Import\Exception\InvalidDataException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class NegativeDistanceStepFilter extends AbstractFilter
{
    /**
     * @param float $LimitForDistanceDifferenceToFix [km]
     */
    public function __construct(
        private readonly float $LimitForDistanceDifferenceToFix = 0.02,
        LoggerInterface $logger = new NullLogger()
    ) {
        parent::__construct($logger);
    }

    public function filter(ActivityDataContainer $container, bool $strict = false): void
    {
        $numberOfPoints = count($container->ContinuousData->Distance);

        for ($i = 1; $i < $numberOfPoints; ++$i) {
            if ($container->ContinuousData->Distance[$i] < $container->ContinuousData->Distance[$i - 1]) {
                if (! $strict && (
                    $container->ContinuousData->Distance[$i] == 0
                    || $this->LimitForDistanceDifferenceToFix >= $container->ContinuousData->Distance[$i - 1] - $container->ContinuousData->Distance[$i]
                    || ($i < $numberOfPoints - 1 && $container->ContinuousData->Distance[$i - 1] < $container->ContinuousData->Distance[$i + 1])
                )) {
                    $container->ContinuousData->Distance[$i] = $container->ContinuousData->Distance[$i - 1];

                    $this->logger->warning(sprintf('Missing or negative distance at #%u fixed.', $i));
                } else {
                    throw new InvalidDataException(sprintf('Negative distance step #%u of %.3f km detected.', $i, $container->ContinuousData->Distance[$i] - $container->ContinuousData->Distance[$i - 1]));
                }
            }
        }
    }
}
