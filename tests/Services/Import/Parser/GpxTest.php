<?php

declare(strict_types=1);

namespace App\Tests\Services\Import\Parser;

use App\Services\Import\Data\ActivityDataContainer;
use App\Services\Import\Exception\UnsupportedFileException;
use App\Services\Import\Parser\Gpx;
use PHPUnit\Framework\Attributes\DataProvider;

#[\PHPUnit\Framework\Attributes\Group('import')]
final class GpxTest extends AbstractActivityParserTestCase
{
    /**
     * @var Gpx
     */
    protected $Parser;

    protected function setUp(): void
    {
        $this->Parser = new Gpx();
    }

    #[DataProvider('invalidXmlProvider')]
    public function testRejectsUnsupportedXml(string $content, string $message): void
    {
        $this->expectException(UnsupportedFileException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->Parser->setFileContent($content);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidXmlProvider(): iterable
    {
        yield 'empty' => ['', 'Invalid XML document.'];
        yield 'no markup' => ['not XML', 'Invalid XML document.'];
        yield 'DTD' => ['<!DOCTYPE gpx><gpx/>', 'XML document type and entity declarations'];
        yield 'entity declaration' => ['<!DOCTYPE gpx [<!ENTITY example "fixture">]><gpx/>', 'XML document type and entity declarations'];
        yield 'UTF-16' => [mb_convert_encoding('<gpx/>', 'UTF-16LE', 'UTF-8'), 'Unsupported XML encoding.'];
        yield 'unsupported declaration' => ['<?xml version="1.0" encoding="UTF-7"?><gpx/>', 'Unsupported XML encoding.'];
    }

    public function testRestoresLibxmlErrorModeAfterSuccessfulParse(): void
    {
        $previous = libxml_use_internal_errors(false);

        try {
            $this->Parser->setFileContent("\xEF\xBB\xBF<gpx/>");

            $this->assertFalse(libxml_use_internal_errors());
            $this->assertSame([], libxml_get_errors());
        } finally {
            libxml_use_internal_errors($previous);
        }
    }

    public function testRestoresLibxmlErrorModeAfterMalformedXml(): void
    {
        $previous = libxml_use_internal_errors(false);

        try {
            $this->expectException(UnsupportedFileException::class);

            $this->Parser->setFileContent('<gpx>');
        } finally {
            $this->assertFalse(libxml_use_internal_errors());
            $this->assertSame([], libxml_get_errors());
            libxml_use_internal_errors($previous);
        }
    }

    public function testRejectsExcessiveXmlDepth(): void
    {
        $this->expectException(UnsupportedFileException::class);

        $this->Parser->setFileContent('<gpx>' . str_repeat('<node>', 300) . str_repeat('</node>', 300) . '</gpx>');
    }

    public function testAcceptsLegacyLatin1Declaration(): void
    {
        $this->Parser->setFileContent('<?xml version="1.0" encoding="ISO-8859-1"?><gpx><metadata><name>' . "\xE4" . '</name></metadata></gpx>');
        $this->Parser->parse();

        $this->assertSame(0, $this->Parser->getNumberOfActivities());
    }

    public function testStandardFile(): void
    {
        $this->parseFile($this->Parser, 'gpx/standard.gpx');

        $this->assertCount(1, $this->Containers);

        // assume that '...Z' time strings are converted to Europe/Berlin (see bootstrap.php)
        $this->assertSame('2013-02-04 21:38', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(60, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEqualsWithDelta(2295, $this->Container->ActivityData->Duration, 15);
        $this->assertEquals(2306, $this->Container->ActivityData->ElapsedTime);
        $this->assertEqualsWithDelta(5.993, $this->Container->ActivityData->Distance, 0.1);

        $this->assertNotEmpty($this->Container->ContinuousData->Time);
        $this->assertNotEmpty($this->Container->ContinuousData->Distance);
        $this->assertNotEmpty($this->Container->ContinuousData->Latitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Longitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Altitude);
        $this->assertEmpty($this->Container->ContinuousData->Temperature);
    }

    protected function getExampleXmlForExtensions(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>
<gpx xmlns="http://www.topografix.com/GPX/1/1" xmlns:gpxdata="http://www.cluetrust.com/XML/GPXDATA/1/0">
	<trk>
		<trkseg>
			<trkpt lat="50.7749991026" lon="6.1125158798">
				<ele>275</ele>
				<time>2013-02-04T20:38:10Z</time>
				<extensions>
					<gpxdata:hr>125</gpxdata:hr>
					<gpxdata:temp>28</gpxdata:temp>
					<gpxdata:cadence>90</gpxdata:cadence>
				</extensions>
			</trkpt>
			<trkpt lat="50.7749992026" lon="6.1125158798">
				<ele>280</ele>
				<time>2013-02-04T20:38:20Z</time>
				<extensions>
					<gpxdata:hr>120</gpxdata:hr>
					<gpxdata:temp>26</gpxdata:temp>
					<gpxdata:cadence>90</gpxdata:cadence>
				</extensions>
			</trkpt>
		</trkseg>
	</trk>
</gpx>';
    }

    public function testExtensions(): void
    {
        $this->parseFileContent($this->Parser, $this->getExampleXmlForExtensions());

        $this->assertCount(1, $this->Containers);

        // Assume '...Z' is converted to Europe/Berlin
        $this->assertSame('2013-02-04 21:38', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(60, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEquals(10, $this->Container->ActivityData->Duration);
        $this->assertEquals(90, $this->Container->ActivityData->AvgCadence);

        $this->assertEquals([0, 10], $this->Container->ContinuousData->Time);
        $this->assertEquals([275, 280], $this->Container->ContinuousData->Altitude);
        $this->assertEquals([125, 120], $this->Container->ContinuousData->HeartRate);
        $this->assertEquals([90, 90], $this->Container->ContinuousData->Cadence);
        $this->assertEquals([28, 26], $this->Container->ContinuousData->Temperature);
    }

    public function testFileFromSpoQ(): void
    {
        $this->parseFile($this->Parser, 'gpx/SpoQ.gpx');

        $this->assertCount(1, $this->Containers);

        // assume that '...Z' time strings are converted to Europe/Berlin (see bootstrap.php)
        $this->assertSame('2013-09-29 11:36', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(120, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEqualsWithDelta(112, $this->Container->ActivityData->AvgHeartRate, 0.5);
        $this->assertSame(132, $this->Container->ActivityData->MaxHeartRate);
    }

    public function testAnotherFileFromSpoQ(): void
    {
        $this->parseFile($this->Parser, 'gpx/SpoQ-2.gpx');

        $this->assertCount(1, $this->Containers);

        // assume that '...Z' time strings are converted to Europe/Berlin (see bootstrap.php)
        $this->assertSame('2014-07-01 10:18', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(120, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEqualsWithDelta(106, $this->Container->ActivityData->AvgHeartRate, 0.5);
        $this->assertSame(128, $this->Container->ActivityData->MaxHeartRate);
    }

    public function testFileFromNavRun500(): void
    {
        $this->parseFile($this->Parser, 'gpx/NavRun500.gpx');

        $this->assertCount(1, $this->Containers);

        // assume that '...Z' time strings are converted to Europe/Berlin (see bootstrap.php)
        $this->assertSame('2015-05-25 14:40', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(120, $this->Container->Metadata->getTimezoneOffset());

        // Original start: 2015-05-25T11:05:01Z
        // New start: 2015-05-25T12:40:01Z (i.e. -1:35:00)
        // New end: 2015-05-25T13:53:01Z
        // Original Pauses:
        // 01:40:39 - 01:45:04 or 12:45:40 - 12:49:33
        // 02:17:09 - 02:24:26 or 13:22:10 - 13:29:18
        // 02:28:57 - 02:46:56 or 13:33:58 - 13:51:53
        // - sum of (large) pauses = 29:41 or 29:00

        $this->assertEqualsWithDelta(3600 + 13 * 60 - 29 * 60, $this->Container->ActivityData->Duration, 10);

        $this->assertNotEmpty($this->Container->ContinuousData->Altitude);

        $this->checkExpectedPauseData([
            [339, 233],
            [2296, 428],
            [2576, 1075],
        ]);
    }

    public function testStandardGpxRoute(): void
    {
        $this->parseFile($this->Parser, 'gpx/Route-only.gpx');

        $this->assertCount(1, $this->Containers);

        $this->assertEqualsWithDelta(0.4, $this->Container->ActivityData->Distance, 0.05);

        $this->assertNotEmpty($this->Container->ContinuousData->Latitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Longitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Altitude);
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/1367
     */
    public function testStravaExport(): void
    {
        $this->parseFile($this->Parser, 'gpx/strava-export.gpx');

        $this->assertCount(1, $this->Containers);

        // Assume '...Z' is converted to Europe/Berlin
        $this->assertSame('2015-12-01 21:11', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(60, $this->Container->Metadata->getTimezoneOffset());
        $this->assertSame('Nachtlauf', $this->Container->Metadata->getDescription());

        $this->assertEqualsWithDelta(87, $this->Container->ActivityData->AvgCadence, 0.5);
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/1936
     */
    public function testThatMissingHeartRatePointsAreFilled(): void
    {
        $this->parseFile($this->Parser, 'gpx/hr-not-always-there.gpx');

        $this->assertCount(1, $this->Containers);

        $this->assertEqualsWithDelta(137, $this->Container->ActivityData->AvgHeartRate, 0.5);

        $this->assertNotContains(0, $this->Container->ContinuousData->HeartRate);
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/1946
     */
    public function testThatExtensionsInNs3FromGarminAreParsed(): void
    {
        $this->parseFile($this->Parser, 'gpx/garmin-ns3-extension.gpx');

        $this->assertCount(1, $this->Containers);

        $this->assertNotEmpty($this->Container->ContinuousData->HeartRate);
        $this->assertNotEmpty($this->Container->ContinuousData->Cadence);
        $this->assertNotEmpty($this->Container->ContinuousData->Temperature);
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/2064
     */
    public function testMixedExtensionsFromMovescount(): void
    {
        $this->parseFile($this->Parser, 'gpx/Movescount-mixed-extensions.gpx');

        $this->assertCount(1, $this->Containers);

        $this->assertNotEmpty($this->Container->ContinuousData->Distance);
        $this->assertNotEmpty($this->Container->ContinuousData->Altitude);
        $this->assertNotEmpty($this->Container->ContinuousData->HeartRate);
        $this->assertNotEmpty($this->Container->ContinuousData->Cadence);
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/2194
     */
    public function testBreakBetweenTrackSegments(): void
    {
        $this->parseFile($this->Parser, 'gpx/break-between-trkseg.gpx');

        $this->assertCount(1, $this->Containers);

        // Assume '...Z' is converted to Europe/Berlin
        $this->assertSame('2010-04-02 10:26', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(120, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEqualsWithDelta(5 * 3600 + 17 * 60 + 21, $this->Container->ActivityData->Duration, 10);

        $this->checkExpectedPauseData([
            [13402, 3780],
        ]);
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/2255
     */
    public function testNegativeTimeStepsFromRunkeeper(): void
    {
        $this->parseFile($this->Parser, 'gpx/runkeeper-negative-time-step-at-start.gpx');

        $this->assertCount(1, $this->Containers);

        $this->assertNotEmpty($this->Container->ContinuousData->Time);

        $this->assertEqualsWithDelta(3329, $this->Container->ActivityData->Duration, 10);
        $this->assertEqualsWithDelta(3329, $this->Container->ActivityData->ElapsedTime, 10);
        $this->assertEqualsWithDelta(151, $this->Container->ActivityData->AvgHeartRate, 0.5);
    }

    public function testAltitudeOfExtensionIsUsedIfElevationIsMissing(): void
    {
        $this->parseFileContent($this->Parser, '<?xml version="1.0"?><gpx version="1.1" creator="test" xmlns:gpxdata="http://www.cluetrust.com/XML/GPXDATA/1/0"><trk><trkseg>'
            . '<trkpt lat="53.500" lon="8.100"><time>2026-06-01T10:00:00Z</time><extensions><gpxdata:altitude>12</gpxdata:altitude></extensions></trkpt>'
            . '<trkpt lat="53.501" lon="8.100"><time>2026-06-01T10:00:30Z</time><extensions><gpxdata:altitude>14</gpxdata:altitude></extensions></trkpt>'
            . '</trkseg></trk></gpx>', false);

        $this->assertSame([12, 14], $this->Container->ContinuousData->Altitude);
    }

    public function testAltitudeAtSeaLevelIsKept(): void
    {
        $this->parseFileContent($this->Parser, '<?xml version="1.0"?><gpx version="1.1" creator="test"><trk><trkseg>'
            . '<trkpt lat="53.500" lon="8.100"><ele>2</ele><time>2026-06-01T10:00:00Z</time></trkpt>'
            . '<trkpt lat="53.501" lon="8.100"><ele>0</ele><time>2026-06-01T10:00:30Z</time></trkpt>'
            . '<trkpt lat="53.502" lon="8.100"><ele>1</ele><time>2026-06-01T10:01:00Z</time></trkpt>'
            . '</trkseg></trk></gpx>', false);

        $this->assertSame([2, 0, 1], $this->Container->ContinuousData->Altitude);
    }

    public function testDecimalsOfAltitudeAreKept(): void
    {
        $this->parseFileContent($this->Parser, '<?xml version="1.0"?><gpx version="1.1" creator="test" xmlns:gpxdata="http://www.cluetrust.com/XML/GPXDATA/1/0"><trk><trkseg>'
            . '<trkpt lat="53.500" lon="8.100"><ele>12.8</ele><time>2026-06-01T10:00:00Z</time></trkpt>'
            . '<trkpt lat="53.501" lon="8.100"><time>2026-06-01T10:00:30Z</time><extensions><gpxdata:altitude>13.4</gpxdata:altitude></extensions></trkpt>'
            . '</trkseg></trk></gpx>', false);

        $this->assertSame([12.8, 13.4], $this->Container->ContinuousData->Altitude);
    }

    #[DataProvider('titleProvider')]
    public function testTitleAndNotes(string $metadata, string $track, string $expectedTitle, string $expectedNotes): void
    {
        $this->parseFileContent($this->Parser, '<?xml version="1.0"?><gpx version="1.1" creator="test"><metadata>' . $metadata . '</metadata>' . $this->track($track) . '</gpx>', false);

        $this->assertSame($expectedTitle, $this->Container->Metadata->getDescription());
        $this->assertSame($expectedNotes, $this->Container->Metadata->getNotes());
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function titleProvider(): iterable
    {
        yield 'no name at all' => ['', '', '', ''];
        yield 'name of the file' => ['<name>File</name>', '', 'File', ''];
        yield 'blank name of the track' => ['<name>File</name>', '<name> </name>', 'File', ''];
        yield 'name of the track is preferred' => ['<name>File</name>', '<name>Track</name>', 'Track', ''];
        yield 'CDATA' => ['', '<name><![CDATA[Run & Fun <3]]></name>', 'Run & Fun <3', ''];
        yield 'description without name' => ['', '<desc><![CDATA[<b>Sunny</b>]]></desc>', 'Sunny', ''];
        yield 'description in addition to the name' => ['', '<name>Track</name><desc>Sunny</desc>', 'Track', 'Sunny'];
        yield 'description equal to the name' => ['', '<name>Track</name><desc>Track</desc>', 'Track', ''];
        yield 'descriptions of file and track' => ['<desc>Windy</desc>', '<name>Track</name><desc>Sunny</desc>', 'Track', "Windy\nSunny"];
        yield 'equal descriptions of file and track' => ['<desc>Sunny</desc>', '<name>Track</name><desc>Sunny</desc>', 'Track', 'Sunny'];
    }

    public function testEachTrackHasItsOwnTitle(): void
    {
        $this->parseFileContent($this->Parser, '<?xml version="1.0"?><gpx version="1.1" creator="test"><metadata><name>File</name></metadata>'
            . $this->track('<name>Warm-up</name>') . $this->track('<name>Race</name>') . '</gpx>', false);

        $this->assertSame(['Warm-up', 'Race'], array_map(
            static fn (ActivityDataContainer $container): string => $container->Metadata->getDescription(),
            $this->Containers
        ));
    }

    private function track(string $details): string
    {
        return '<trk>' . $details . '<trkseg>'
            . '<trkpt lat="53.500" lon="8.100"><ele>2</ele><time>2026-06-01T10:00:00Z</time></trkpt>'
            . '<trkpt lat="53.501" lon="8.100"><ele>3</ele><time>2026-06-01T10:00:30Z</time></trkpt>'
            . '</trkseg></trk>';
    }
}
