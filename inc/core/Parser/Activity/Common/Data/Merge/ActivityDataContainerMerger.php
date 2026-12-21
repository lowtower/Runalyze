<?php

declare(strict_types=1);

namespace Runalyze\Parser\Activity\Common\Data\Merge;

use Runalyze\Parser\Activity\Common\Data\ActivityDataContainer;

class ActivityDataContainerMerger
{
    protected ActivityDataContainer $ResultingContainer;

    public function __construct(ActivityDataContainer $firstContainer, ActivityDataContainer $secondContainer)
    {
        $this->ResultingContainer = clone $firstContainer;

        $this->mergeContainerIntoResult($secondContainer);
    }

    protected function mergeContainerIntoResult(ActivityDataContainer $container): void
    {
        $this->forwardMergingToClassesFor($container);
        $this->copyPropertiesIfEmptyFrom($container);
    }

    protected function forwardMergingToClassesFor(ActivityDataContainer $container): void
    {
        new MetadataMerger($this->ResultingContainer->Metadata, $container->Metadata)->merge();
        new ActivityDataMerger($this->ResultingContainer->ActivityData, $container->ActivityData)->merge();
        new ContinuousDataMerger($this->ResultingContainer->ContinuousData, $container->ContinuousData)->merge();
        new FitDetailsMerger($this->ResultingContainer->FitDetails, $container->FitDetails)->merge();
        new WeatherDataMerger($this->ResultingContainer->WeatherData, $container->WeatherData)->merge();
    }

    protected function copyPropertiesIfEmptyFrom(ActivityDataContainer $container): void
    {
        if ($this->ResultingContainer->Rounds->isEmpty() && ! $container->Rounds->isEmpty()) {
            $this->ResultingContainer->Rounds = clone $container->Rounds;
        }

        if ($this->ResultingContainer->Pauses->isEmpty() && ! $container->Pauses->isEmpty()) {
            $this->ResultingContainer->Pauses = clone $container->Pauses;
        }

        if ($this->ResultingContainer->RRIntervals === []) {
            $this->ResultingContainer->RRIntervals = $container->RRIntervals;
        }
    }

    public function getResultingContainer(): ActivityDataContainer
    {
        return $this->ResultingContainer;
    }
}
