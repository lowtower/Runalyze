<?php

namespace Runalyze\Bundle\CoreBundle\Services\Import\Data;

use Runalyze\Bundle\CoreBundle\Component\Activity\Pause\PauseCollection;
use Runalyze\Bundle\CoreBundle\Component\Activity\Round\RoundCollection;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\SelfEvaluationFeeling;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherData;
use RuntimeException;

final class ActivityDataContainer
{
    public Metadata $Metadata;

    public ActivityData $ActivityData;

    public ContinuousData $ContinuousData;

    private ContinuousDataAdapter $ContinuousDataAdapter;

    public RoundCollection $Rounds;

    public PauseCollection $Pauses;

    public PauseCollection $PausesToApply;

    public FitDetails $FitDetails;

    public WeatherData $WeatherData;

    /**
     * @var array<int, float|int>
     */
    public array $RRIntervals = [];

    public function __construct()
    {
        $this->Metadata = new Metadata();
        $this->ActivityData = new ActivityData();
        $this->ContinuousData = new ContinuousData();
        $this->ContinuousDataAdapter = new ContinuousDataAdapter($this->ContinuousData);
        $this->Rounds = new RoundCollection();
        $this->Pauses = new PauseCollection();
        $this->PausesToApply = new PauseCollection();
        $this->FitDetails = new FitDetails();
        $this->WeatherData = new WeatherData();
    }

    public function __clone()
    {
        $this->Metadata = clone $this->Metadata;
        $this->ActivityData = clone $this->ActivityData;
        $this->ContinuousData = clone $this->ContinuousData;
        $this->ContinuousDataAdapter = new ContinuousDataAdapter($this->ContinuousData);
        $this->Rounds = clone $this->Rounds;
        $this->Pauses = clone $this->Pauses;
        $this->PausesToApply = clone $this->PausesToApply;
        $this->FitDetails = clone $this->FitDetails;
        $this->WeatherData = clone $this->WeatherData;
    }

    /**
     * @return self copy that takes over the values that are missing here from the other container
     * @throws RuntimeException if the continuous data have a different number of points
     */
    public function mergedWith(self $other): self
    {
        $result = clone $this;
        $result->Metadata->fillFrom($other->Metadata);
        $result->ActivityData->fillFrom($other->ActivityData);
        $result->ContinuousData->fillFrom($other->ContinuousData);
        $result->FitDetails->fillFrom($other->FitDetails);
        $result->WeatherData->fillFrom($other->WeatherData);

        if ($result->Rounds->isEmpty()) {
            $result->Rounds = clone $other->Rounds;
        }

        if ($result->Pauses->isEmpty()) {
            $result->Pauses = clone $other->Pauses;
        }

        if ($result->RRIntervals === []) {
            $result->RRIntervals = $other->RRIntervals;
        }

        return $result;
    }

    public function completeContinuousData(): void
    {
        $this->ContinuousDataAdapter->filterUnwantedZeros();
        $this->ContinuousDataAdapter->clearEmptyArrays();
        $this->ContinuousDataAdapter->calculateDistancesIfRequired();
        $this->ContinuousDataAdapter->correctCadenceIfRequired();
        $this->ContinuousDataAdapter->correctPreNullGpsIfRequired();

        // Fenix 6 files can end without a heart rate, old Mapjack files can start without an altitude.
        $this->ContinuousDataAdapter->correctArraySurroundedNulls($this->ContinuousData->HeartRate);
        $this->ContinuousDataAdapter->correctArraySurroundedNulls($this->ContinuousData->Altitude);

        $this->completeRoundsIfRequired();
        $this->applyPauses();
    }

    public function completeActivityData(): void
    {
        $this->ActivityData->completeFromContinuousData($this->ContinuousData, $this->Rounds);
        $this->ActivityData->completeFromRounds($this->Rounds);
        $this->ActivityData->completeFromPauses($this->Pauses);

        // A single round is not needed in the final result, but it must remain
        // available until ActivityData has inherited its summary values.
        $this->clearRoundsIfOnlyOneRoundIsThere();

        $this->WeatherData->Temperature = $this->ActivityData->AvgTemperature ?? $this->ContinuousDataAdapter->getAverageTemperature() ?? $this->WeatherData->Temperature;
        $this->applySelfEvaluation();

        if ($this->Metadata->getTypeName() === '' && ($this->ActivityData->PaceGoal ?? []) !== []) {
            $this->Metadata->setTypeName('PG');
        }
    }

    /**
     * The converter ignores type names that the sport does not have.
     */
    private function applySelfEvaluation(): void
    {
        $effort = $this->FitDetails->SelfEvaluationPerceivedEffort;
        $typeName = match ([$effort, $this->FitDetails->SelfEvaluationFeeling]) {
            [1, SelfEvaluationFeeling::VeryStrong->value] => 'RG',
            [1, SelfEvaluationFeeling::Strong->value] => 'GA',
            [10, SelfEvaluationFeeling::VeryWeak->value] => 'TR',
            default => null,
        };

        if ($typeName !== null && $this->Metadata->getTypeName() === '') {
            $this->Metadata->setTypeName($typeName);
        } elseif ($effort !== null && $effort !== 0) {
            $this->ActivityData->RPE = $effort;
        }
    }

    private function completeRoundsIfRequired(): void
    {
        if (! $this->Rounds->isEmpty() && $this->ContinuousData->Time !== [] && $this->ContinuousData->Distance !== []) {
            if ($this->Rounds->getTotalDuration() === 0.0) {
                new RoundCollectionFiller($this->Rounds)->fillTimesFromArray(
                    $this->ContinuousData->Time,
                    $this->ContinuousData->Distance
                );
            } elseif ($this->Rounds->getTotalDistance() === 0.0) {
                new RoundCollectionFiller($this->Rounds)->fillDistancesFromArray(
                    $this->ContinuousData->Time,
                    $this->ContinuousData->Distance
                );
            }

            if ($this->Metadata->getTypeName() === '' && $this->Rounds->hasIntervalRounds()) {
                $this->Metadata->setTypeName('IT');
            }
        }
    }

    private function clearRoundsIfOnlyOneRoundIsThere(): void
    {
        if ($this->Rounds->count() === 1) {
            $this->Rounds->clear();
        }
    }

    private function applyPauses(): void
    {
        if (! $this->PausesToApply->isEmpty() && $this->ContinuousData->Time !== []) {
            $this->Pauses = $this->ContinuousDataAdapter->applyPauses($this->PausesToApply);
            $this->PausesToApply->clear();

            $this->ContinuousDataAdapter->reIndexArrays();
        }
    }
}
