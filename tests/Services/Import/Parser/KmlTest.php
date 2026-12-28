<?php

declare(strict_types=1);

namespace App\Tests\Services\Import\Parser;

use App\Services\Import\Converter\KmzConverter;
use App\Services\Import\Exception\UnsupportedFileException;
use App\Services\Import\Parser\Kml;
use PHPUnit\Framework\Attributes\TestWith;

#[\PHPUnit\Framework\Attributes\Group('import')]
final class KmlTest extends AbstractActivityParserTestCase
{
    /**
     * @var Kml
     */
    protected $Parser;

    protected function setUp(): void
    {
        $this->Parser = new Kml();
    }

    public function testIncorrectXmlFile(): void
    {
        $this->Parser->setFileContent('<any><xml><file></file></xml></any>');

        $this->expectException(UnsupportedFileException::class);

        $this->Parser->parse();
    }

    public function testStandardFileWithRouteOnly(): void
    {
        $this->parseFile($this->Parser, 'kml/Route-only.kml');

        $this->assertEqualsWithDelta(0.4, $this->Container->ActivityData->Distance, 0.05);

        $this->assertNotEmpty($this->Container->ContinuousData->Distance);
        $this->assertNotEmpty($this->Container->ContinuousData->Latitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Longitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Altitude);

        $this->assertEmpty($this->Container->ContinuousData->Time);
    }

    public function testStandardFileWithRouteOnlyWithZeros(): void
    {
        $this->parseFile($this->Parser, 'kml/Route-only-with-zeros.kml');

        $this->assertEqualsWithDelta(0.4, $this->Container->ActivityData->Distance, 0.05);

        $this->assertCount(11, $this->Container->ContinuousData->Distance);
    }

    public function testStandardFileMultiLineWithoutAltitude(): void
    {
        $this->parseFile($this->Parser, 'kml/multi-line-without-altitude.kml');

        $this->assertEqualsWithDelta(2.25, $this->Container->ActivityData->Distance, 0.05);

        $this->assertNotEmpty($this->Container->ContinuousData->Distance);
        $this->assertNotEmpty($this->Container->ContinuousData->Latitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Longitude);

        $this->assertEmpty($this->Container->ContinuousData->Time);
        $this->assertEmpty($this->Container->ContinuousData->Altitude);
    }

    public function testTomTomFile(): void
    {
        $this->parseFile($this->Parser, 'kml/TomTom.kml');

        // assume that '...Z' time strings are converted to Europe/Berlin (see bootstrap.php)
        $this->assertSame('2013-09-08 10:34', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(120, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEquals(3637, $this->Container->ActivityData->Duration);
        $this->assertEquals(3788, $this->Container->ActivityData->ElapsedTime);
        $this->assertEqualsWithDelta(12.816, $this->Container->ActivityData->Distance, 0.1);
        $this->assertEqualsWithDelta(808, $this->Container->ActivityData->EnergyConsumption, 10);

        $this->assertNotEmpty($this->Container->ContinuousData->Time);
        $this->assertNotEmpty($this->Container->ContinuousData->Distance);
        $this->assertNotEmpty($this->Container->ContinuousData->Latitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Longitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Altitude);
    }

    public function testTomTomFileWithoutDistance(): void
    {
        $this->parseFile($this->Parser, 'kml/TomTom-without-distance-extension.kml');

        // assume that '...Z' time strings are converted to Europe/Berlin (see bootstrap.php)
        $this->assertSame('2015-03-15 07:29', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(60, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEquals(5 * 3600 + 50 * 60 + 6, $this->Container->ActivityData->Duration);
        $this->assertEqualsWithDelta(12.816, $this->Container->ActivityData->Distance, 0.1);

        $this->assertNotEmpty($this->Container->ContinuousData->Time);
        $this->assertNotEmpty($this->Container->ContinuousData->Distance);
        $this->assertNotEmpty($this->Container->ContinuousData->Latitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Longitude);
    }

    public function testSpartanUltraFileWithTemperature(): void
    {
        $this->parseFile($this->Parser, 'kml/Suunto-Spartan-Ultra.kml');

        $this->assertEqualsWithDelta(0.098, $this->Container->ActivityData->Distance, 0.001);

        $this->assertNotEmpty($this->Container->ContinuousData->Time);
        $this->assertNotEmpty($this->Container->ContinuousData->Distance);
        $this->assertNotEmpty($this->Container->ContinuousData->Latitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Longitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Altitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Cadence);
        $this->assertNotEmpty($this->Container->ContinuousData->Temperature);
    }

    public function testZippedFile(): void
    {
        $this->convertAndParseFile(new KmzConverter(), $this->Parser, 'kmz/Baechenstock.kmz', 'kmz/Baechenstock.kmz.doc.kml');

        $this->assertEqualsWithDelta(12.896, $this->Container->ActivityData->Distance, 0.001);

        $this->assertNotEmpty($this->Container->ContinuousData->Latitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Longitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Altitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Distance);
    }

    public function testTrackWithoutTimestampsIsNotSupported(): void
    {
        $this->Parser->setFileContent('<kml xmlns:gx="http://www.google.com/kml/ext/2.2"><Document><Folder><gx:Track><gx:coord>7.78 49.77 100</gx:coord></gx:Track></Folder></Document></kml>');

        $this->expectException(UnsupportedFileException::class);
        $this->expectExceptionMessageIsOrContains('does not contain any timestamps');

        $this->Parser->parse();
    }

    public function testInvalidCoordinatesAreIgnored(): void
    {
        $this->parseFileContent($this->Parser, "<kml><Document><Placemark><LineString><coordinates>7.78,49.77\nlongitude,latitude\n7.76,49.78</coordinates></LineString></Placemark></Document></kml>");

        $this->assertSame([49.77, 49.78], $this->Container->ContinuousData->Latitude);
        $this->assertSame([7.78, 7.76], $this->Container->ContinuousData->Longitude);
        $this->assertEqualsWithDelta(1.816, $this->Container->ActivityData->Distance, 0.001);
    }

    public function testPauseAcrossMidnightKeepsItsDuration(): void
    {
        $this->parseFileContent($this->Parser, '<kml xmlns:gx="http://www.google.com/kml/ext/2.2"><Document>'
            . '<Folder id="pause_resume">'
            . '<Placemark><description>23:59:00</description><styleUrl>#pause</styleUrl></Placemark>'
            . '<Placemark><description>00:04:00</description><styleUrl>#resume</styleUrl></Placemark>'
            . '</Folder>'
            . '<Folder><gx:Track>'
            . '<when>2026-06-01T23:58:00Z</when><when>2026-06-01T23:59:00Z</when><when>2026-06-02T00:04:00Z</when><when>2026-06-02T00:05:00Z</when>'
            . '<gx:coord>7.780 49.770 100</gx:coord><gx:coord>7.782 49.770 100</gx:coord><gx:coord>7.782 49.770 100</gx:coord><gx:coord>7.784 49.770 100</gx:coord>'
            . '</gx:Track></Folder></Document></kml>');

        $this->assertSame([0, 60, 60, 120], $this->Container->ContinuousData->Time);
        $this->checkExpectedPauseData([
            [60, 300],
        ]);
    }

    #[TestWith(['kml/Route-only.kml', 'route-only'])]
    #[TestWith(['kml/multi-line-without-altitude.kml', '2015-12-25: Langer Lauf'])]
    #[TestWith(['kml/TomTom.kml', 'Running_10:34:59 AM_08-Sep-2013'])]
    #[TestWith(['kml/TomTom-without-distance-extension.kml', 'Baechenstock'])]
    #[TestWith(['kml/Suunto-Spartan-Ultra.kml', ''])]
    public function testTitleIsTheNameOfTheOutermostElement(string $file, string $title): void
    {
        $this->parseFile($this->Parser, $file);

        $this->assertSame($title, $this->Container->Metadata->getDescription());
    }

    public function testFileWithNamespacePrefix(): void
    {
        $this->parseFileContent($this->Parser, '<kml:kml xmlns:kml="http://www.opengis.net/kml/2.2"><kml:Document><kml:name>Morning run</kml:name>'
            . "<kml:Placemark><kml:LineString><kml:coordinates>7.78,49.77\n7.76,49.78</kml:coordinates></kml:LineString></kml:Placemark></kml:Document></kml:kml>");

        $this->assertSame('Morning run', $this->Container->Metadata->getDescription());
        $this->assertSame([49.77, 49.78], $this->Container->ContinuousData->Latitude);
    }
}
