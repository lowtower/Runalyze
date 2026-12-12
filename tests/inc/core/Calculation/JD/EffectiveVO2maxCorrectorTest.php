<?php

declare(strict_types=1);

namespace Runalyze\Tests\Calculation\JD;

use Runalyze\Model\Activity;
use Runalyze\Sports\Running\VO2max\EffectiveVO2maxCorrector;

#[\PHPUnit\Framework\Attributes\Group('dependsOn')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
final class EffectiveVO2maxCorrectorTest extends \PHPUnit\Framework\TestCase
{
    protected \PDOforRunalyze $DB;

    protected function setUp(): void
    {
        \SessionAccountHandler::setAccount([
            'id' => 0,
            'username' => 'runalyze',
            'language' => 'de',
            'timezone' => '43',
            'mail' => 'noreply@runalyze.com',
        ]);

        $this->DB = \DB::getInstance();
        $this->DB->setAccountID(0);

        $this->DB->exec('DELETE FROM `runalyze_raceresult`');
        $this->DB->exec('DELETE FROM `runalyze_training`');

        EffectiveVO2maxCorrector::setGlobalFactor(1.0);
    }

    protected function tearDown(): void
    {
        $this->DB->exec('DELETE FROM `runalyze_raceresult`');
        $this->DB->exec('DELETE FROM `runalyze_training`');

        EffectiveVO2maxCorrector::setGlobalFactor(1.0);
    }

    public function testConstructorUsesDefaultGlobalFactor(): void
    {
        $corrector = new EffectiveVO2maxCorrector();

        $this->assertEqualsWithDelta(1.0, $corrector->factor(), PHP_FLOAT_EPSILON);
    }

    public function testConstructorUsesConfiguredGlobalFactor(): void
    {
        EffectiveVO2maxCorrector::setGlobalFactor(1.25);

        $corrector = new EffectiveVO2maxCorrector();

        $this->assertEqualsWithDelta(1.25, $corrector->factor(), PHP_FLOAT_EPSILON);
    }

    public function testConstructorUsesExplicitFactorInsteadOfGlobalFactor(): void
    {
        EffectiveVO2maxCorrector::setGlobalFactor(1.25);

        $corrector = new EffectiveVO2maxCorrector(1.5);

        $this->assertEqualsWithDelta(1.5, $corrector->factor(), PHP_FLOAT_EPSILON);
    }

    public function testExplicitZeroDoesNotSelectTheGlobalFactor(): void
    {
        EffectiveVO2maxCorrector::setGlobalFactor(1.25);

        $this->assertEqualsWithDelta(0.0, new EffectiveVO2maxCorrector(0.0)->factor(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(1.25, new EffectiveVO2maxCorrector()->factor(), PHP_FLOAT_EPSILON);
    }

    public function testFactorIsCalculatedFromActivity(): void
    {
        $activity = new Activity\Entity([
            Activity\Entity::VO2MAX => 50.0,
            Activity\Entity::VO2MAX_BY_TIME => 60.0,
        ]);

        $corrector = new EffectiveVO2maxCorrector();

        $this->assertEqualsWithDelta(
            1.2,
            $corrector->fromActivity($activity),
            0.0001
        );

        $this->assertEqualsWithDelta(
            1.2,
            $corrector->factor(),
            0.0001
        );
    }

    public function testFactorFromActivityFallsBackToOneWithoutHeartRateVo2max(): void
    {
        $activity = new Activity\Entity([
            Activity\Entity::VO2MAX => 0.0,
            Activity\Entity::VO2MAX_BY_TIME => 60.0,
        ]);

        $corrector = new EffectiveVO2maxCorrector(1.5);

        $this->assertEqualsWithDelta(1.0, $corrector->fromActivity($activity), PHP_FLOAT_EPSILON);

        $this->assertEqualsWithDelta(1.0, $corrector->factor(), PHP_FLOAT_EPSILON);
    }

    public function testFactorIsCalculatedFromDatabase(): void
    {
        $sportId = \Runalyze\Configuration::General()->runningSport();

        $firstActivityId = $this->insertActivity(
            $sportId,
            50.0,
            55.0
        );

        $secondActivityId = $this->insertActivity(
            $sportId,
            50.0,
            60.0
        );

        $thirdActivityId = $this->insertActivity(
            $sportId,
            50.0,
            57.5
        );

        $this->insertRaceResult($firstActivityId);
        $this->insertRaceResult($secondActivityId);
        $this->insertRaceResult($thirdActivityId);

        $corrector = new EffectiveVO2maxCorrector();

        $this->assertEqualsWithDelta(
            1.2,
            $corrector->fromDatabase(
                $this->DB,
                \SessionAccountHandler::getId(),
                $sportId
            ),
            0.0001
        );

        $this->assertEqualsWithDelta(
            1.2,
            $corrector->factor(),
            0.0001
        );
    }

    public function testDatabaseLookupOnlyConsidersConfiguredSport(): void
    {
        $runningSportId = \Runalyze\Configuration::General()->runningSport();
        $otherSportId = $runningSportId + 1000;

        $runningActivityId = $this->insertActivity(
            $runningSportId,
            50.0,
            55.0
        );

        $otherActivityId = $this->insertActivity(
            $otherSportId,
            50.0,
            100.0
        );

        $this->insertRaceResult($runningActivityId);
        $this->insertRaceResult($otherActivityId);

        $corrector = new EffectiveVO2maxCorrector();

        $this->assertEqualsWithDelta(
            1.1,
            $corrector->fromDatabase(
                $this->DB,
                \SessionAccountHandler::getId(),
                $runningSportId
            ),
            0.0001
        );
    }

    public function testDatabaseLookupIgnoresActivitiesWithoutUsableVo2max(): void
    {
        $sportId = \Runalyze\Configuration::General()->runningSport();

        $validActivityId = $this->insertActivity(
            $sportId,
            50.0,
            55.0,
            1
        );

        $ignoredActivityId = $this->insertActivity(
            $sportId,
            50.0,
            100.0,
            0
        );

        $this->insertRaceResult($validActivityId);
        $this->insertRaceResult($ignoredActivityId);

        $corrector = new EffectiveVO2maxCorrector();

        $this->assertEqualsWithDelta(
            1.1,
            $corrector->fromDatabase(
                $this->DB,
                \SessionAccountHandler::getId(),
                $sportId
            ),
            0.0001
        );
    }

    public function testDatabaseLookupFallsBackToOneWithoutMatchingRace(): void
    {
        $corrector = new EffectiveVO2maxCorrector(1.5);

        $result = $corrector->fromDatabase(
            $this->DB,
            \SessionAccountHandler::getId(),
            \Runalyze\Configuration::General()->runningSport()
        );

        $this->assertEqualsWithDelta(1.0, $result, PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(1.0, $corrector->factor(), PHP_FLOAT_EPSILON);
    }

    private function insertActivity(
        int $sportId,
        float $vo2max,
        float $vo2maxByTime,
        int $useVo2max = 1
    ): int {
        return (int) $this->DB->insert(
            'training',
            [
                'time',
                'distance',
                'sportid',
                's',
                'vo2max',
                'vo2max_by_time',
                'use_vo2max',
            ],
            [
                time(),
                10.0,
                $sportId,
                3600,
                $vo2max,
                $vo2maxByTime,
                $useVo2max,
            ]
        );
    }

    private function insertRaceResult(int $activityId): int
    {
        return (int) $this->DB->insert(
            'raceresult',
            [
                'activity_id',
                'official_time',
            ],
            [
                $activityId,
                3600,
            ]
        );
    }
}
