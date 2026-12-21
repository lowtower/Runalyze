<?php

namespace Runalyze\Parser\Activity\Common\Filter;

use Runalyze\Parser\Activity\Common\Data\ActivityDataContainer;
use Runalyze\Parser\Activity\Common\Data\ContinuousData;
use Runalyze\Parser\Activity\Common\Exception\InvalidDataException;

class NegativeTimeStepFilter extends AbstractFilter
{
    public function filter(ActivityDataContainer $container, bool $strict = false): void
    {
        $negativeTimeSteps = $this->detectNegativeTimeSteps($container->ContinuousData->Time, $strict);

        if ($negativeTimeSteps !== []) {
            $this->tryToHandleNegativeTimeSteps($negativeTimeSteps, $container->ContinuousData);
        }
    }

    /**
     * @param array<int, mixed> $time
     * @return array<int, float|int> [time array index => duration]
     * @throws InvalidDataException
     */
    protected function detectNegativeTimeSteps(array $time, bool $strict): array
    {
        $negativeTimeSteps = [];
        $numberOfPoints = count($time);

        for ($i = 1; $i < $numberOfPoints; ++$i) {
            if ($time[$i] < $time[$i - 1]) {
                if ($strict) {
                    throw new InvalidDataException(sprintf('Negative time step #%u of %ds detected.', $i, $time[$i] - $time[$i - 1]));
                }

                $negativeTimeSteps[$i] = $time[$i - 1] - $time[$i];
            }
        }

        return $negativeTimeSteps;
    }

    /**
     * @param array<int, float|int> $negativeTimeSteps
     */
    protected function tryToHandleNegativeTimeSteps(array $negativeTimeSteps, ContinuousData $continuousData): void
    {
        $indicesToRemove = [];

        foreach ($negativeTimeSteps as $index => $duration) {
            if (isset($continuousData->Time[$index + 1]) && $continuousData->Time[$index + 1] >= $continuousData->Time[$index - 1]) {
                $indicesToRemove[] = $index;

                $this->logger->warning(sprintf('Negative time step #%u of %ds removed.', $index, -$duration));
            } else {
                throw new InvalidDataException(sprintf('Unrecoverable negative time step #%u of %ds detected.', $index, -$duration));
            }
        }

        if ($indicesToRemove !== []) {
            $this->removeInvalidIndices($indicesToRemove, $continuousData);
        }
    }

    /**
     * @param array<int, int> $indicesToRemove
     */
    protected function removeInvalidIndices(array $indicesToRemove, ContinuousData $continuousData): void
    {
        $arrayKeys = $continuousData->getPropertyNamesOfArrays();

        foreach ($arrayKeys as $i => $key) {
            if (empty($continuousData->{$key})) {
                unset($arrayKeys[$i]);
            }
        }

        foreach (array_reverse($indicesToRemove) as $index) {
            foreach ($arrayKeys as $key) {
                unset($continuousData->{$key}[$index]);
            }
        }

        foreach ($arrayKeys as $key) {
            $continuousData->{$key} = array_values($continuousData->{$key});
        }
    }
}
