<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import;

use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Runalyze\Bundle\CoreBundle\Services\Import\Data\ActivityDataContainer;
use Runalyze\Bundle\CoreBundle\Services\Import\Exception\InvalidDataException;
use Runalyze\Bundle\CoreBundle\Services\Import\Filter\FilterInterface;
use Runalyze\Bundle\CoreBundle\Services\Import\Filter\InvalidRRIntervalFilter;
use Runalyze\Bundle\CoreBundle\Services\Import\Filter\NegativeDistanceStepFilter;
use Runalyze\Bundle\CoreBundle\Services\Import\Filter\NegativePauseFilter;
use Runalyze\Bundle\CoreBundle\Services\Import\Filter\NegativeTimeStepFilter;
use Runalyze\Bundle\CoreBundle\Services\Import\Filter\NonMatchingArraySizeFilter;
use Runalyze\Bundle\CoreBundle\Services\Import\Filter\OutOfRangeValueFilter;

#[WithMonologChannel('activity_uploads')]
readonly class ActivityDataContainerFilter
{
    public function __construct(
        private LoggerInterface $logger = new NullLogger()
    ) {}

    /**
     * @throws InvalidDataException if the data is invalid and cannot be fixed
     */
    public function filter(ActivityDataContainer $container): void
    {
        foreach ($this->filters() as $filter) {
            $filter->filter($container);
        }
    }

    /**
     * @return list<FilterInterface>
     */
    private function filters(): array
    {
        return [
            new InvalidRRIntervalFilter($this->logger),
            new NegativeDistanceStepFilter(logger: $this->logger),
            new NegativePauseFilter($this->logger),
            new NegativeTimeStepFilter($this->logger),
            new NonMatchingArraySizeFilter($this->logger),
            new OutOfRangeValueFilter($this->logger),
        ];
    }
}
