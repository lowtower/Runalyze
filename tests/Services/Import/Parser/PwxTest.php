<?php

declare(strict_types=1);

namespace App\Tests\Services\Import\Parser;

use App\Services\Import\Parser\Pwx;
use PHPUnit\Framework\Attributes\TestWith;

#[\PHPUnit\Framework\Attributes\Group('import')]
final class PwxTest extends AbstractActivityParserTestCase
{
    /**
     * @var Pwx
     */
    protected $Parser;

    protected function setUp(): void
    {
        $this->Parser = new Pwx();
    }

    public function testFileWithoutDistance(): void
    {
        $this->parseFile($this->Parser, 'pwx/without-dist.pwx');

        $this->assertSame('2009-02-10 06:15', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertEquals(null, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEqualsWithDelta(1646, $this->Container->ActivityData->Duration, 30);
        $this->assertEqualsWithDelta(4.891, $this->Container->ActivityData->Distance, 0.1);

        $this->assertSame('Stuart', $this->Container->Metadata->getDescription());
        $this->assertSame('Apple, iPhone (SERIAL_NUMBER)', $this->Container->Metadata->getCreatorDetails());

        $this->assertTrue($this->Container->Rounds->isEmpty());
    }

    /**
     * Test: standard file
     * Filename: "with-dist.pwx"
     */
    public function testWithDist(): void
    {
        $this->parseFile($this->Parser, 'pwx/with-dist.pwx');

        $this->assertSame('2008-11-16 11:40', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertEquals(null, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEqualsWithDelta(6978, $this->Container->ActivityData->Duration, 30);
        $this->assertEqualsWithDelta(16.049, $this->Container->ActivityData->Distance, 0.1);

        $this->assertSame('Blue Sky trail with Dan and Ian', $this->Container->Metadata->getDescription());
        $this->assertSame('Garmin, Edge 205/305 (EDGE305 Software Version 3.20)', $this->Container->Metadata->getCreatorDetails());

        $this->assertCount(4, $this->Container->Rounds);
    }

    /**
     * Test: standard file
     * Filename: "with-dist-and-hr.pwx"
     */
    public function testWithDistAndHr(): void
    {
        $this->parseFile($this->Parser, 'pwx/with-dist-and-hr.pwx');

        $this->assertEqualsWithDelta(13539, $this->Container->ActivityData->Duration, 30);
        $this->assertEqualsWithDelta(89.535, $this->Container->ActivityData->Distance, 0.1);
        $this->assertEqualsWithDelta(148, $this->Container->ActivityData->AvgHeartRate, 2);
        $this->assertEqualsWithDelta(174, $this->Container->ActivityData->MaxHeartRate, 2);
    }

    public function testFileWithPower(): void
    {
        $this->parseFile($this->Parser, 'pwx/with-power.pwx');

        $this->assertNotEmpty($this->Container->ContinuousData->Power);
        $this->assertGreaterThan(0, $this->Container->ActivityData->AvgPower);

        $this->assertCount(18, $this->Container->Rounds);
    }

    public function testIntervals(): void
    {
        $this->parseFile($this->Parser, 'pwx/intervals.pwx');

        $this->assertSame('2015-08-05', gmdate('Y-m-d', $this->Container->Metadata->getTimestamp()));

        $this->assertEqualsWithDelta(4813 - 289, $this->Container->ActivityData->Duration, 30);
        $this->assertEqualsWithDelta(15.00, $this->Container->ActivityData->Distance, 0.1);

        $this->assertCount(9, $this->Container->Rounds);

        $this->checkExpectedPauseData([
            [635, 3, 155, 154],
            [637, 286, 154, 154],
        ]);
    }

    public function testZeroDegreesAreNotTreatedAsMissing(): void
    {
        $this->parseFileContent(
            $this->Parser,
            '<?xml version="1.0"?><pwx><workout><device id="test"/><time>2026-01-10T10:00:00</time>'
            . '<sample><timeoffset>1</timeoffset><dist>3</dist><temp>0</temp></sample>'
            . '<sample><timeoffset>2</timeoffset><dist>6</dist></sample></workout></pwx>',
            false
        );

        $this->assertEquals([0, null], $this->Container->ContinuousData->Temperature);
    }

    public function testDecimalsOfAltitudeAreKept(): void
    {
        $this->parseFileContent(
            $this->Parser,
            '<?xml version="1.0"?><pwx><workout><device id="test"/><time>2026-01-10T10:00:00</time>'
            . '<sample><timeoffset>1</timeoffset><dist>3</dist><alt>12.8</alt></sample>'
            . '<sample><timeoffset>2</timeoffset><dist>6</dist><alt>13.2</alt></sample></workout></pwx>',
            false
        );

        $this->assertSame([12.8, 13.2], $this->Container->ContinuousData->Altitude);
    }

    #[TestWith(['<title>Morning run</title><cmt>Sunny</cmt>', 'Morning run', 'Sunny'])]
    #[TestWith(['<title>Morning run</title>', 'Morning run', ''])]
    #[TestWith(['<title/><cmt>Sunny</cmt>', 'Sunny', ''])]
    #[TestWith(['<cmt>Sunny</cmt>', 'Sunny', ''])]
    #[TestWith(['', '', ''])]
    public function testCommentIsOnlyUsedAsTitleWithoutTitle(string $details, string $title, string $notes): void
    {
        $this->parseFileContent(
            $this->Parser,
            '<?xml version="1.0"?><pwx><workout>' . $details . '<device id="test"/><time>2026-01-10T10:00:00</time>'
            . '<sample><timeoffset>1</timeoffset><dist>3</dist></sample></workout></pwx>',
            false
        );

        $this->assertSame($title, $this->Container->Metadata->getDescription());
        $this->assertSame($notes, $this->Container->Metadata->getNotes());
    }
}
