<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Import\Data;

use PHPUnit\Framework\Attributes\DataProvider;
use Runalyze\Bundle\CoreBundle\Component\Activity\Pause\Pause;
use Runalyze\Bundle\CoreBundle\Component\Activity\Round\Round;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\SelfEvaluationFeeling;
use Runalyze\Bundle\CoreBundle\Services\Import\Data\ActivityDataContainer;

final class ActivityDataContainerTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var ActivityDataContainer
     */
    protected $FirstContainer;

    /**
     * @var ActivityDataContainer
     */
    protected $SecondContainer;

    protected function setUp(): void
    {
        $this->FirstContainer = new ActivityDataContainer();
        $this->SecondContainer = new ActivityDataContainer();
    }

    public function testThatMergeWorksWithEmptyObjects(): void
    {
        $result = $this->FirstContainer->mergedWith($this->SecondContainer);

        $this->assertCount(0, $result->Rounds);
        $this->assertCount(0, $result->Pauses);
        $this->assertSame([], $result->RRIntervals);
    }

    public function testThatObjectsAreCloned(): void
    {
        $newContainer = $this->FirstContainer->mergedWith($this->SecondContainer);

        $this->assertNotSame($newContainer, $this->FirstContainer);
        $this->assertNotSame($newContainer->Metadata, $this->FirstContainer->Metadata);
        $this->assertNotSame($newContainer->ActivityData, $this->FirstContainer->ActivityData);
        $this->assertNotSame($newContainer->ContinuousData, $this->FirstContainer->ContinuousData);
        $this->assertNotSame($newContainer->WeatherData, $this->FirstContainer->WeatherData);
        $this->assertNotSame($newContainer->FitDetails, $this->FirstContainer->FitDetails);
        $this->assertNotSame($newContainer->Rounds, $this->FirstContainer->Rounds);
        $this->assertNotSame($newContainer->Pauses, $this->FirstContainer->Pauses);
    }

    public function testMergingPausesAndRounds(): void
    {
        $this->SecondContainer->Rounds->add(new Round(1.0, 317));
        $this->SecondContainer->Rounds->add(new Round(1.0, 286));
        $this->SecondContainer->Pauses->add(new Pause(317, 21));

        $newContainer = $this->FirstContainer->mergedWith($this->SecondContainer);

        $this->assertCount(2, $newContainer->Rounds);
        $this->assertCount(1, $newContainer->Pauses);
    }

    public function testMergingOfRRIntervals(): void
    {
        $this->SecondContainer->RRIntervals = [620, 650, 630, 642];

        $newContainer = $this->FirstContainer->mergedWith($this->SecondContainer);

        $this->assertEquals([620, 650, 630, 642], $newContainer->RRIntervals);
    }

    #[DataProvider('selfEvaluations')]
    public function testSelfEvaluationSetsTheTypeOrThePerceivedExertion(?int $effort, ?SelfEvaluationFeeling $feeling, string $knownType, string $expectedType, ?int $expectedRpe): void
    {
        $this->FirstContainer->Metadata->setTypeName($knownType);
        $this->FirstContainer->FitDetails->SelfEvaluationPerceivedEffort = $effort;
        $this->FirstContainer->FitDetails->SelfEvaluationFeeling = $feeling?->value;

        $this->FirstContainer->completeActivityData();

        $this->assertSame($expectedType, $this->FirstContainer->Metadata->getTypeName());
        $this->assertSame($expectedRpe, $this->FirstContainer->ActivityData->RPE);
    }

    /**
     * @return iterable<string, array{int|null, SelfEvaluationFeeling|null, string, string, int|null}>
     */
    public static function selfEvaluations(): iterable
    {
        yield 'very easy and very strong is a regeneration run' => [1, SelfEvaluationFeeling::VeryStrong, '', 'RG', null];
        yield 'very easy and strong is basic endurance' => [1, SelfEvaluationFeeling::Strong, '', 'GA', null];
        yield 'maximum effort and very weak is a tempo run' => [10, SelfEvaluationFeeling::VeryWeak, '', 'TR', null];
        yield 'known type is kept' => [1, SelfEvaluationFeeling::Strong, 'IT', 'IT', 1];
        yield 'other combination' => [5, SelfEvaluationFeeling::Strong, '', '', 5];
        yield 'effort without feeling' => [1, null, '', '', 1];
        yield 'effort zero is not set' => [0, SelfEvaluationFeeling::Strong, '', '', null];
        yield 'no evaluation' => [null, null, '', '', null];
    }

    public function testPaceGoalSetsTheTypeIfItIsUnknown(): void
    {
        $this->FirstContainer->ActivityData->PaceGoal = [[
            't_s' => 60,
            'dist_m' => 200,
            'pp_t_s' => 60,
            'pp_dist_m' => 200,
        ]];

        $this->FirstContainer->completeActivityData();

        $this->assertSame('PG', $this->FirstContainer->Metadata->getTypeName());
    }

    public function testWeatherTemperatureIsReplacedByTheMeasuredTemperature(): void
    {
        $this->FirstContainer->WeatherData->Temperature = 10;
        $this->FirstContainer->completeActivityData();
        $this->assertSame(10, $this->FirstContainer->WeatherData->Temperature);

        $this->FirstContainer->ContinuousData->Temperature = [20, null, 21];
        $this->FirstContainer->completeActivityData();
        $this->assertSame(20.5, $this->FirstContainer->WeatherData->Temperature);

        $this->FirstContainer->ActivityData->AvgTemperature = 19;
        $this->FirstContainer->completeActivityData();
        $this->assertSame(19, $this->FirstContainer->WeatherData->Temperature);
    }
}
