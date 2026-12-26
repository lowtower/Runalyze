<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Doctrine\Types;

use Runalyze\Bundle\CoreBundle\Component\Activity\Pause\Pause;
use Runalyze\Bundle\CoreBundle\Component\Activity\Pause\PauseCollection;
use Runalyze\Bundle\CoreBundle\Doctrine\Types\RunalyzePauseArray;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class RunalyzePauseArrayTest extends \PHPUnit\Framework\TestCase
{
    protected RunalyzePauseArray $Type;

    protected function setUp(): void
    {
        $type = new RunalyzePauseArray();
        $this->Type = $type;
    }

    public function testEmptyData(): void
    {
        $PlatformMockStub = $this->createStub(\Doctrine\DBAL\Platforms\AbstractPlatform::class);
        $this->assertNull($this->Type->convertToDatabaseValue(null, $PlatformMockStub));
        $this->assertNull($this->Type->convertToDatabaseValue('', $PlatformMockStub));
        $this->assertNull($this->Type->convertToDatabaseValue(new PauseCollection(), $PlatformMockStub));

        $nullResult = $this->Type->convertToPHPValue(null, $PlatformMockStub);
        $this->assertTrue($nullResult->isEmpty());

        $emptyResult = $this->Type->convertToPHPValue('', $PlatformMockStub);
        $this->assertTrue($emptyResult->isEmpty());
    }

    public function testSimpleData(): void
    {
        $collection = new PauseCollection([
            new Pause(123, 50),
            new Pause(234, 10)->setHeartRateDetails(160, 140),
            new Pause(345, 120)->setRecoveryDetails(120, 90),
            new Pause(456, 63)->setPerformanceCondition(-4),
        ]);
        $PlatformMockStub = $this->createStub(\Doctrine\DBAL\Platforms\AbstractPlatform::class);

        $newCollection = $this->Type->convertToPHPValue($this->Type->convertToDatabaseValue($collection, $PlatformMockStub), $PlatformMockStub);

        $this->assertCount(4, $newCollection);
        $this->assertSame(123, $newCollection[0]->getTimeIndex());
        $this->assertEquals(50, $newCollection[0]->getDuration());
        $this->assertSame(160, $newCollection[1]->getHeartRateAtStart());
        $this->assertSame(140, $newCollection[1]->getHeartRateAtEnd());
        $this->assertSame(120, $newCollection[2]->getHeartRateAtRecovery());
        $this->assertSame(90, $newCollection[2]->getTimeUntilRecovery());
        $this->assertSame(-4, $newCollection[3]->getPerformanceCondition());
    }

    public function testLegacyExample(): void
    {
        $collection = $this->Type->convertToPHPValue(
            '[{"time":93,"duration":46,"hr-start":136,"hr-end":91},'
            . '{"time":339,"duration":49,"hr-start":150,"hr-end":109},'
            . '{"time":621,"duration":9,"hr-start":142,"hr-end":140}]',
            $this->createStub(\Doctrine\DBAL\Platforms\AbstractPlatform::class)
        );

        $this->assertCount(3, $collection);
        $this->assertSame([93, 46.0, 136, 91], [$collection[0]->getTimeIndex(), $collection[0]->getDuration(), $collection[0]->getHeartRateAtStart(), $collection[0]->getHeartRateAtEnd()]);
        $this->assertSame([339, 49.0, 150, 109], [$collection[1]->getTimeIndex(), $collection[1]->getDuration(), $collection[1]->getHeartRateAtStart(), $collection[1]->getHeartRateAtEnd()]);
        $this->assertSame([621, 9.0, 142, 140], [$collection[2]->getTimeIndex(), $collection[2]->getDuration(), $collection[2]->getHeartRateAtStart(), $collection[2]->getHeartRateAtEnd()]);
    }

    public function testBrokenExample(): void
    {
        $collection = $this->Type->convertToPHPValue(
            '[{"time":93,"duration":46,"hr-start":136,"hr-end":91},'
            . '{"time":339,"duration":49,"hr-start":150,"hr-end":109},'
            . '{"time":621,"duration":9,"hr-sta',
            $this->createStub(\Doctrine\DBAL\Platforms\AbstractPlatform::class)
        );

        $this->assertTrue($collection->isEmpty());
    }

    public function testInvalidPausesAndValuesAreIgnored(): void
    {
        $collection = $this->Type->convertToPHPValue(
            '[1,"x",{"time":"x","duration":null,"hr-start":"a","hr-end":90,"pc":"x"},{"time":"60","duration":"10.5"}]',
            $this->createStub(\Doctrine\DBAL\Platforms\AbstractPlatform::class)
        );

        $this->assertCount(2, $collection);
        $this->assertSame([0, 0.0], [$collection[0]->getTimeIndex(), $collection[0]->getDuration()]);
        $this->assertFalse($collection[0]->hasHeartRateDetails());
        $this->assertSame([60, 10.5], [$collection[1]->getTimeIndex(), $collection[1]->getDuration()]);
    }
}
