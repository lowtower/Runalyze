<?php

declare(strict_types=1);

namespace App\Tests\Services\Import\Parser;

use App\Services\Import\Parser\Trk;

#[\PHPUnit\Framework\Attributes\Group('import')]
final class TrkTest extends AbstractActivityParserTestCase
{
    /**
     * @var Trk
     */
    protected $Parser;

    protected function setUp(): void
    {
        $this->Parser = new Trk();
    }

    public function testMinimalExample(): void
    {
        $this->parseFile($this->Parser, 'trk/minimal-example.trk');

        $this->assertSame('06-04-2015 15:37:38', gmdate('d-m-Y H:i:s', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(120, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEquals(
            [0, 1, 2, 3, 4, 5, 6],
            $this->Container->ContinuousData->Time
        );
        $this->assertEquals(
            [108, 108, 107, 107, 107, 107, 107],
            $this->Container->ContinuousData->HeartRate
        );
        $this->assertEquals(
            [15,  15,  15,  16,  16,  16,  16],
            $this->Container->ContinuousData->Temperature
        );
        $this->assertEquals(
            [188.6, 188.6, 188.6, 188.6, 188.6, 188.6, 188.6],
            $this->Container->ContinuousData->Altitude
        );

        $this->assertNotEmpty($this->Container->ContinuousData->Latitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Longitude);
    }

    public function testFileWithPause(): void
    {
        $this->parseFile($this->Parser, 'trk/with-pause.trk');

        $this->assertSame('12-04-2015 11:23:00', gmdate('d-m-Y H:i:s', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(120, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEquals(range(0, 20), $this->Container->ContinuousData->Time);
        $this->assertEmpty($this->Container->ContinuousData->HeartRate);
        $this->assertNotEmpty($this->Container->ContinuousData->Latitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Longitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Altitude);
    }

    public function testMissingAltitudeAndTemperatureAreNotImportedAsZero(): void
    {
        $content = "T A 50.2 8.8 06-APR-15 13:37:38 S -1\nT A 50.2 8.8 06-APR-15 13:37:39 S 189";

        $this->parseFileContent($this->Parser, $content, false);

        $this->assertSame([null, 189], $this->Container->ContinuousData->Altitude);
        $this->assertSame([null, null], $this->Container->ContinuousData->Temperature);
    }

    public function testDecimalsOfAltitudeAreKept(): void
    {
        $content = "T A 50.2 8.8 06-APR-15 13:37:38 S 188.8\nT A 50.2 8.8 06-APR-15 13:37:39 S 189.2";

        $this->parseFileContent($this->Parser, $content, false);

        $this->assertSame([188.8, 189.2], $this->Container->ContinuousData->Altitude);
    }
}
