<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Entity;

use Runalyze\Bundle\CoreBundle\Entity\Training;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class TrainingTest extends \PHPUnit\Framework\TestCase
{
    protected Training $Activity;

    protected function setUp(): void
    {
        $this->Activity = new Training(new \Runalyze\Tests\Fake\FakeTranslator());
    }

    public function testCloningSplits(): void
    {
        $oldSplits = $this->Activity->getSplits();
        $this->Activity->setSplitsToClone();

        $this->assertNotSame($this->Activity->getSplits(), $oldSplits);
    }

    public function testSetWindDegNormalizesExactly360ToZero(): void
    {
        $training = new Training(new \Runalyze\Tests\Fake\FakeTranslator());

        $training->setWindDeg(360);

        $this->assertSame(0, $training->getWindDeg());
    }

    public function testSetWindDegLeavesValuesInsideValidRangeUnchanged(): void
    {
        $training = new Training(new \Runalyze\Tests\Fake\FakeTranslator());

        $training->setWindDeg(0);
        $this->assertSame(0, $training->getWindDeg());

        $training->setWindDeg(180);
        $this->assertSame(180, $training->getWindDeg());

        $training->setWindDeg(359);
        $this->assertSame(359, $training->getWindDeg());
    }

    public function testSetWindDegNormalizesValuesAboveOneFullRotation(): void
    {
        $training = new Training(new \Runalyze\Tests\Fake\FakeTranslator());

        $training->setWindDeg(720);
        $this->assertSame(0, $training->getWindDeg());

        $training->setWindDeg(365);
        $this->assertSame(5, $training->getWindDeg());
    }

    public function testSetWindDegNormalizesNegativeValuesIntoPositiveRange(): void
    {
        $training = new Training(new \Runalyze\Tests\Fake\FakeTranslator());

        $training->setWindDeg(-10);
        $this->assertSame(350, $training->getWindDeg());
    }

    public function testSetWindDegNormalizesValuesBelowOneFullNegativeRotation(): void
    {
        $training = new Training(new \Runalyze\Tests\Fake\FakeTranslator());

        $training->setWindDeg(-370);
        $this->assertSame(350, $training->getWindDeg());
    }

    public function testSetWindDegNormalizesExactlyNegative360ToZero(): void
    {
        $training = new Training(new \Runalyze\Tests\Fake\FakeTranslator());

        $training->setWindDeg(-360);

        $this->assertSame(0, $training->getWindDeg());
    }

    public function testSetWindDegAcceptsNull(): void
    {
        $training = new Training(new \Runalyze\Tests\Fake\FakeTranslator());

        $training->setWindDeg(null);

        $this->assertNull($training->getWindDeg());
    }

    public function testSetWindDegReturnsSelfForFluentChaining(): void
    {
        $training = new Training(new \Runalyze\Tests\Fake\FakeTranslator());

        $result = $training->setWindDeg(90);

        $this->assertSame($training, $result);
    }

    public function testHeartRateZoneDataPreservesImportedAndHydratedValues(): void
    {
        $this->assertNull($this->Activity->getHrZoneBounds());
        $this->assertNull($this->Activity->getFitSecondsInHrZones());

        $this->Activity->setHrZoneBounds(['104', '129', '144']);
        $this->Activity->setFitSecondsInHrZones([20, 160.5, 0, null]);

        $this->assertSame(['104', '129', '144'], $this->Activity->getHrZoneBounds());
        $this->assertSame([20, 160.5, 0, null], $this->Activity->getFitSecondsInHrZones());

        $this->Activity->setHrZoneBounds([104, 129, null]);

        $this->assertSame([104, 129, null], $this->Activity->getHrZoneBounds());

        $this->Activity->setHrZoneBounds(null);
        $this->Activity->setFitSecondsInHrZones(null);

        $this->assertNull($this->Activity->getHrZoneBounds());
        $this->assertNull($this->Activity->getFitSecondsInHrZones());
    }

    public function testAdditionalSplitsPreserveImportedObjectsAndHydratedArrays(): void
    {
        $this->assertNull($this->Activity->getSplitsAdditional());

        $row = [
            'repetitions' => 12,
            'weight' => 7.5,
        ];
        $imported = [
            'keys' => ['repetitions', 'weight'],
            'data' => [(object) $row, (object) []],
        ];
        $hydrated = [
            'keys' => ['repetitions', 'weight'],
            'data' => [$row, []],
        ];

        $this->Activity->setSplitsAdditional($imported);
        $this->assertSame($imported, $this->Activity->getSplitsAdditional());

        $this->Activity->setSplitsAdditional($hydrated);
        $this->assertSame($hydrated, $this->Activity->getSplitsAdditional());

        $this->Activity->setSplitsAdditional(null);
        $this->assertNull($this->Activity->getSplitsAdditional());
    }

    public function testPaceGoalPreservesActualAndPlannedValues(): void
    {
        $this->assertNull($this->Activity->getPaceGoal());

        $paceGoal = [
            [
                't_s' => 310,
                'dist_m' => 1000.0,
                'pp_t_s' => 300.0,
                'pp_dist_m' => 1000.0,
            ],
        ];

        $this->Activity->setPaceGoal($paceGoal);
        $this->assertSame($paceGoal, $this->Activity->getPaceGoal());

        $this->Activity->setPaceGoal(null);
        $this->assertNull($this->Activity->getPaceGoal());
    }
}
