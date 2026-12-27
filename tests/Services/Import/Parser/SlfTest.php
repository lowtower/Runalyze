<?php

declare(strict_types=1);

namespace App\Tests\Services\Import\Parser;

use App\Services\Import\Parser\Slf;

#[\PHPUnit\Framework\Attributes\Group('import')]
final class SlfTest extends AbstractActivityParserTestCase
{
    /**
     * @var Slf
     */
    protected $Parser;

    protected function setUp(): void
    {
        $this->Parser = new Slf();
    }

    public function testStandardFileWithoutDistance(): void
    {
        $this->parseFile($this->Parser, 'slf/Standard.slf');

        $this->assertSame('2012-04-29 12:58', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(120, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEquals(1257, $this->Container->ActivityData->Duration);
        $this->assertEquals(1357, $this->Container->ActivityData->ElapsedTime);
        $this->assertEqualsWithDelta(5.282, $this->Container->ActivityData->Distance, 0.1);
        $this->assertEqualsWithDelta(163, $this->Container->ActivityData->AvgHeartRate, 1);
        $this->assertSame(174, $this->Container->ActivityData->MaxHeartRate);
        $this->assertEqualsWithDelta(306, $this->Container->ActivityData->EnergyConsumption, 1);

        $this->assertNotEmpty($this->Container->ContinuousData->HeartRate);
    }

    public function testAnotherFile(): void
    {
        $this->parseFile($this->Parser, 'slf/2012_10_14__13_19_.slf');

        $this->assertSame('2012-10-14 13:19', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(120, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEqualsWithDelta(1803, $this->Container->ActivityData->Duration, 30);
        $this->assertEqualsWithDelta(4.109, $this->Container->ActivityData->Distance, 0.1);
        $this->assertEqualsWithDelta(120, $this->Container->ActivityData->AvgHeartRate, 1);
        $this->assertSame(135, $this->Container->ActivityData->MaxHeartRate);
        $this->assertEqualsWithDelta(243, $this->Container->ActivityData->EnergyConsumption, 1);
    }

    public function testVersion4File(): void
    {
        $this->parseFile($this->Parser, 'slf/DatacenterVersion4-HM.slf');

        $this->assertSame('2015-03-29 11:10', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(120, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEquals(5559, $this->Container->ActivityData->Duration);
        $this->assertEqualsWithDelta(20.88, $this->Container->ActivityData->Distance, 0.1);
        $this->assertEqualsWithDelta(163, $this->Container->ActivityData->AvgHeartRate, 1);
        $this->assertSame(169, $this->Container->ActivityData->MaxHeartRate);
        $this->assertEqualsWithDelta(1068, $this->Container->ActivityData->EnergyConsumption, 1);

        $this->assertCount(14, $this->Container->Rounds);
        $this->assertEquals(269, $this->Container->Rounds[0]->getDuration());
        $this->assertEqualsWithDelta(5559, $this->Container->Rounds->getTotalDuration(), 7);
    }

    public function testVersion4WithoutEntriesFile(): void
    {
        $this->parseFile($this->Parser, 'slf/slf4-without-entries-.slf');

        $this->assertSame('2015-02-03 10:01', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(60, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEquals(2766, $this->Container->ActivityData->Duration);
        $this->assertEqualsWithDelta(7.42, $this->Container->ActivityData->Distance, 0.1);
        $this->assertEqualsWithDelta(138, $this->Container->ActivityData->AvgHeartRate, 1);
        $this->assertSame(162, $this->Container->ActivityData->MaxHeartRate);
        $this->assertEqualsWithDelta(404, $this->Container->ActivityData->EnergyConsumption, 1);

        $this->assertTrue($this->Container->Rounds->isEmpty());
    }

    public function testTitleOfVersion3File(): void
    {
        $this->parseFileContent($this->Parser, '<Log revision="210"><GeneralInformation><Name><![CDATA[Morning run]]></Name><StartDate>Sun Apr 29 12:58:44 GMT+0200 2012</StartDate></GeneralInformation>'
            . '<LogEntries><LogEntry><Time>5</Time><TimeAbsolute>5</TimeAbsolute><DistanceAbsolute>15</DistanceAbsolute><IsPause>false</IsPause></LogEntry></LogEntries></Log>', false);

        $this->assertSame('Morning run', $this->Container->Metadata->getDescription());
    }

    public function testTitleOfVersion4File(): void
    {
        $this->parseFile($this->Parser, 'slf/DatacenterVersion4-HM.slf');

        $this->assertSame('Freiburg HM', $this->Container->Metadata->getDescription());
    }
}
