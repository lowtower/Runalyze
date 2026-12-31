<?php

declare(strict_types=1);

namespace App\Services\Import;

use App\Services\Import\Data\ActivityDataContainer;
use App\Services\Import\Exception\InvalidDataException;
use App\Services\Import\Exception\ParserException;
use App\Services\Import\Filter\FilterInterface;
use App\Services\Import\Filter\InvalidRRIntervalFilter;
use App\Services\Import\Filter\NegativeDistanceStepFilter;
use App\Services\Import\Filter\NegativePauseFilter;
use App\Services\Import\Filter\NegativeTimeStepFilter;
use App\Services\Import\Filter\NonMatchingArraySizeFilter;
use App\Services\Import\Filter\OutOfRangeValueFilter;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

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

    public function logFailure(string $fileName, ParserException $exception): void
    {
        $this->logger->error(sprintf('Activity data of %s cannot be used.', pathinfo($fileName, PATHINFO_BASENAME)), [
            'exception' => $exception,
        ]);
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
