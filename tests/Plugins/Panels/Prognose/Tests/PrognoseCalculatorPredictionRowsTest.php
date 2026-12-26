<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Panels\Prognose\Tests;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Model\Prognosis\PrognosisInterface;
use Runalyze\Bundle\CoreBundle\Repository\RaceresultRepository;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Metrics\Velocity\Unit\SecondsPerKilometer;
use Runalyze\Metrics\Velocity\Unit\SecondsPerMile;
use Runalyze\Plugins\Panels\Prognose\PrognoseCalculatorPersonalBestProvider;
use Runalyze\Plugins\Panels\Prognose\PrognoseCalculatorPredictionRows;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('plugin')]
final class PrognoseCalculatorPredictionRowsTest extends TestCase
{
    public function testRendersPredictionAndLinkedPersonalBestForCustomDistance(): void
    {
        $account = $this->account();
        $raceResults = $this->createMock(RaceresultRepository::class);
        $raceResults->expects($this->once())
            ->method('findPersonalBestDetailsForDistances')
            ->with($account, 3, [5.72])
            ->willReturn([
                '5.72' => [
                    'activity_id' => 51,
                    'seconds' => 2064.0,
                ],
            ]);

        $activity = $this->createStub(Training::class);
        $activity->method('getTime')->willReturn(1700000000);

        $trainings = $this->createMock(TrainingRepository::class);
        $trainings->expects($this->once())
            ->method('findForAccount')
            ->with(51, 12)
            ->willReturn($activity);

        $rows = $this->calculator($raceResults, $trainings)->calculate(
            $account,
            3,
            [5.72],
            $this->prognosis(2100.0),
            new SecondsPerKilometer(),
            new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC)
        );

        $this->assertCount(1, $rows);
        $this->assertSame("5,720\u{00A0}km", $rows[0]['distance']);
        $this->assertStringNotContainsString('&nbsp;', $rows[0]['distance']);
        $this->assertStringContainsString("\u{00A0}km", $rows[0]['distance']);
        $this->assertSame('35:00', $rows[0]['prognosis']);
        $this->assertSame('34:24', $rows[0]['pb']);
        $this->assertSame('- 0:36', $rows[0]['diff']);
        $this->assertSame('minus', $rows[0]['diff-class']);
        $this->assertSame('6:07/km', $rows[0]['prognosis-pace']);
        $this->assertSame('6:01/km', $rows[0]['pb-pace']);
        $this->assertStringContainsString('<a class="training " href="activity/51" rel="51" data-runalyze-close-overlay>', $rows[0]['pb-date']);
        $this->assertStringNotContainsString('onclick', $rows[0]['pb-date']);
    }

    public function testRendersPredictionsWithoutPersonalBests(): void
    {
        $raceResults = $this->createMock(RaceresultRepository::class);
        $raceResults->expects($this->once())
            ->method('findPersonalBestDetailsForDistances')
            ->willReturn([]);
        $trainings = $this->createMock(TrainingRepository::class);
        $trainings->expects($this->never())->method('findForAccount');

        $rows = $this->calculator($raceResults, $trainings)->calculate(
            $this->account(),
            3,
            [8.9],
            $this->prognosis(2400.0),
            new SecondsPerMile(),
            new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::IMPERIAL)
        );

        $this->assertCount(1, $rows);
        $this->assertSame('-', $rows[0]['pb']);
        $this->assertSame('-', $rows[0]['pb-pace']);
        $this->assertSame('-', $rows[0]['pb-vo2max']);
        $this->assertSame('-', $rows[0]['pb-date']);
        $this->assertSame('-', $rows[0]['diff']);
        $this->assertSame("5.530\u{00A0}mi", $rows[0]['distance']);
        $this->assertStringNotContainsString('&nbsp;', $rows[0]['distance']);
        $this->assertStringContainsString("\u{00A0}mi", $rows[0]['distance']);
        $this->assertSame('7:15/mi', $rows[0]['prognosis-pace']);
    }

    public function testFormatsTrackDistancesWithNonbreakingSpaceBeforeMeters(): void
    {
        $raceResults = $this->createMock(RaceresultRepository::class);
        $raceResults->expects($this->once())
            ->method('findPersonalBestDetailsForDistances')
            ->with($this->isInstanceOf(Account::class), 3, [1.0, 3.0, 5.0])
            ->willReturn([]);

        $trainings = $this->createMock(TrainingRepository::class);
        $trainings->expects($this->never())->method('findForAccount');

        $rows = $this->calculator($raceResults, $trainings)->calculate(
            $this->account(),
            3,
            [1.0, 3.0, 5.0],
            $this->prognosis(1200.0),
            new SecondsPerKilometer(),
            new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC)
        );

        $this->assertSame("1.000\u{00A0}m", $rows[0]['distance']);
        $this->assertSame("3.000\u{00A0}m", $rows[1]['distance']);
        $this->assertSame("5,000\u{00A0}km", $rows[2]['distance']);
    }

    public function testReturnsNoRowsOrDatabaseQueriesForInvalidPrognosis(): void
    {
        $raceResults = $this->createMock(RaceresultRepository::class);
        $raceResults->expects($this->never())->method('findPersonalBestDetailsForDistances');
        $trainings = $this->createMock(TrainingRepository::class);
        $trainings->expects($this->never())->method('findForAccount');

        $prognosis = $this->createStub(PrognosisInterface::class);
        $prognosis->method('areValuesValid')->willReturn(false);

        $this->assertSame([], $this->calculator($raceResults, $trainings)->calculate(
            $this->account(),
            3,
            [5.72],
            $prognosis,
            new SecondsPerKilometer(),
            new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC)
        ));
    }

    public function testRendersNoPredictionForNullPrognosisSeconds(): void
    {
        $raceResults = $this->createMock(RaceresultRepository::class);
        $raceResults->expects($this->once())
            ->method('findPersonalBestDetailsForDistances')
            ->willReturn([]);
        $trainings = $this->createMock(TrainingRepository::class);
        $trainings->expects($this->never())->method('findForAccount');

        $rows = $this->calculator($raceResults, $trainings)->calculate(
            $this->account(),
            3,
            [5.72],
            $this->prognosis(null),
            new SecondsPerKilometer(),
            new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC)
        );

        $this->assertSame('-', $rows[0]['prognosis']);
        $this->assertSame('-:--/km', $rows[0]['prognosis-pace']);
        $this->assertSame('-', $rows[0]['prognosis-vo2max']);
        $this->assertSame('-', $rows[0]['diff']);
    }

    private function account(): Account
    {
        $account = $this->createStub(Account::class);
        $account->method('getId')->willReturn(12);

        return $account;
    }

    private function prognosis(?float $seconds): PrognosisInterface
    {
        $prognosis = $this->createStub(PrognosisInterface::class);
        $prognosis->method('areValuesValid')->willReturn(true);
        $prognosis->method('getSeconds')->willReturn($seconds);

        return $prognosis;
    }

    private function calculator(
        RaceresultRepository $raceResults,
        TrainingRepository $trainings
    ): PrognoseCalculatorPredictionRows {
        return new PrognoseCalculatorPredictionRows(new PrognoseCalculatorPersonalBestProvider($raceResults, $trainings), new \Runalyze\Tests\Fake\FakeTranslator());
    }
}
