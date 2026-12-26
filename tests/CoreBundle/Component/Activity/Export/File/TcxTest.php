<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Export\File;

use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\RouteSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\File\Tcx;
use Runalyze\Bundle\CoreBundle\Services\Import\Parser\Tcx as TcxParser;
use Runalyze\Tests\Fake\FakeContext;
use Runalyze\Tests\Fake\FakeTranslator;
use SimpleXMLElement;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class TcxTest extends TestCase
{
    public function testThatEmptyContextIsNotPossible(): void
    {
        $Exporter = new Tcx(FakeContext::emptyContext(), new FakeTranslator());

        $this->assertFalse($Exporter->isPossible());
    }

    public function testFileCreationForOutdoorActivity(): void
    {
        $Exporter = new Tcx(FakeContext::outdoorContext(), new FakeTranslator());
        $Exporter->createFileWithoutDirectDownload();

        $content = $Exporter->fileContent();

        $this->assertNotSame('', $content);
        $this->assertStringContainsString('<TrainingCenterDatabase', $content);

        $xml = new SimpleXMLElement($content);
        $Activity = $xml->Activities->Activity;

        // outdoorContext() has distance of 2.0 km -> at least one lap
        $this->assertGreaterThan(0, count($Activity->Lap));

        // at least one trackpoint should exist over all laps
        $trackpointCount = 0;
        foreach ($Activity->Lap as $Lap) {
            $trackpointCount += count($Lap->Track->Trackpoint);
        }

        $this->assertGreaterThan(0, $trackpointCount);

        // outdoorContext() provides HEARTRATE, CADENCE, GEOHASHES, ELEVATIONS_ORIGINAL -> each once expected in content
        // pace is derived from Distance+Time -> Extensions/TPX/Speed are created
        $this->assertStringContainsString('<HeartRateBpm>', $content);
        $this->assertStringContainsString('<Cadence>', $content);
        $this->assertStringContainsString('<Position>', $content);
        $this->assertStringContainsString('<AltitudeMeters>', $content);
        $this->assertStringContainsString('<Extensions>', $content);
        $this->assertStringContainsString('ns3:Speed', $content);

        // no power-sensor in the fixture
        $this->assertStringNotContainsString('ns3:Watts', $content);
    }

    public function testFileCreationForIndoorActivity(): void
    {
        $Exporter = new Tcx(FakeContext::indoorContext(), new FakeTranslator());
        $Exporter->createFileWithoutDirectDownload();

        $content = $Exporter->fileContent();

        $this->assertNotSame('', $content);
        $this->assertStringContainsString('<TrainingCenterDatabase', $content);

        $xml = new SimpleXMLElement($content);
        $Activity = $xml->Activities->Activity;

        $this->assertGreaterThan(0, count($Activity->Lap));

        $trackpointCount = 0;
        foreach ($Activity->Lap as $Lap) {
            $trackpointCount += count($Lap->Track->Trackpoint);
        }

        $this->assertGreaterThan(0, $trackpointCount);

        // indoorContext() provides HEARTRATE, but no route, no cadence
        $this->assertStringContainsString('<HeartRateBpm>', $content);
        $this->assertStringNotContainsString('<Position>', $content);
        $this->assertStringNotContainsString('<AltitudeMeters>', $content);
        $this->assertStringNotContainsString('<Cadence>', $content);
        $this->assertStringNotContainsString('<Extensions>', $content);
    }

    public function testMinimalExampleWithOnlyTime(): void
    {
        $Exporter = new Tcx(FakeContext::withDefaultSport(
            new ActivityDetails([
                ActivityDetails::TIMESTAMP => time(),
                ActivityDetails::TIMESTAMP_CREATED => time(),
                ActivityDetails::TIME_IN_SECONDS => 600,
            ], new FakeTranslator()),
            new TrackSeries([
                TrackSeries::TIME => [100, 200, 300, 400, 500, 600],
            ])
        ), new FakeTranslator());
        $Exporter->createFileWithoutDirectDownload();

        $parser = new TcxParser();
        $parser->setFileContent($Exporter->fileContent());
        $parser->parse();

        $this->assertSame(1, $parser->getNumberOfActivities());
        $this->assertNotEmpty($parser->getActivityDataContainer()->ContinuousData->Time);
        $this->assertNotEmpty($parser->getActivityDataContainer()->ContinuousData->Distance);
        $this->assertNotEmpty($parser->getActivityDataContainer()->ContinuousData->HeartRate);
    }

    public function testMinimalExampleWithTimeAndHeartrate(): void
    {
        $Exporter = new Tcx(FakeContext::withDefaultSport(
            new ActivityDetails([
                ActivityDetails::TIMESTAMP => time(),
                ActivityDetails::TIMESTAMP_CREATED => time(),
                ActivityDetails::TIME_IN_SECONDS => 600,
            ], new FakeTranslator()),
            new TrackSeries([
                TrackSeries::TIME => [100, 200, 300, 400, 500, 600],
                TrackSeries::HEARTRATE => [120, 130, 140, 140, 150, 160],
            ])
        ), new FakeTranslator());
        $Exporter->createFileWithoutDirectDownload();

        $parser = new TcxParser();
        $parser->setFileContent($Exporter->fileContent());
        $parser->parse();

        $this->assertSame(1, $parser->getNumberOfActivities());
        $this->assertNotEmpty($parser->getActivityDataContainer()->ContinuousData->Time);
        $this->assertNotEmpty($parser->getActivityDataContainer()->ContinuousData->HeartRate);
    }

    public function testMinimalExampleWithCompleteTrackdata(): void
    {
        $Exporter = new Tcx(FakeContext::withDefaultSport(
            new ActivityDetails([
                ActivityDetails::TIMESTAMP => time(),
                ActivityDetails::TIMESTAMP_CREATED => time(),
                ActivityDetails::TIME_IN_SECONDS => 600,
            ], new FakeTranslator()),
            new TrackSeries([
                TrackSeries::TIME => [100, 200, 300, 400, 500, 600],
                TrackSeries::HEARTRATE => [120, 130, 140, 140, 150, 160],
                TrackSeries::DISTANCE => [0.4, 0.8, 1.2, 1.6, 2.0, 2.4],
                TrackSeries::CADENCE => [90, 90, 90, 90, 90, 90],
                TrackSeries::POWER => [100, 150, 150, 200, 150, 100],
            ])
        ), new FakeTranslator());
        $Exporter->createFileWithoutDirectDownload();

        $parser = new TcxParser();
        $parser->setFileContent($Exporter->fileContent());
        $parser->parse();

        $this->assertSame(1, $parser->getNumberOfActivities());
        $this->assertNotEmpty($parser->getActivityDataContainer()->ContinuousData->Time);
        $this->assertNotEmpty($parser->getActivityDataContainer()->ContinuousData->Distance);
        $this->assertNotEmpty($parser->getActivityDataContainer()->ContinuousData->HeartRate);
        $this->assertNotEmpty($parser->getActivityDataContainer()->ContinuousData->Cadence);
        $this->assertNotEmpty($parser->getActivityDataContainer()->ContinuousData->Power);
    }

    public function testMinimalExampleWithOnlyElevationForRoute(): void
    {
        $Exporter = new Tcx(FakeContext::withDefaultSport(
            new ActivityDetails([
                ActivityDetails::TIMESTAMP => time(),
                ActivityDetails::TIMESTAMP_CREATED => time(),
                ActivityDetails::TIME_IN_SECONDS => 600,
            ], new FakeTranslator()),
            new TrackSeries([
                TrackSeries::TIME => [100, 200, 300, 400, 500, 600],
                TrackSeries::HEARTRATE => [120, 130, 140, 140, 150, 160],
            ]),
            new RouteSeries([
                RouteSeries::ELEVATIONS_ORIGINAL => [230, 235, 232, 235, 225, 230],
            ])
        ), new FakeTranslator());
        $Exporter->createFileWithoutDirectDownload();

        $parser = new TcxParser();
        $parser->setFileContent($Exporter->fileContent());
        $parser->parse();

        $this->assertSame(1, $parser->getNumberOfActivities());
        $this->assertNotEmpty($parser->getActivityDataContainer()->ContinuousData->Time);
        $this->assertNotEmpty($parser->getActivityDataContainer()->ContinuousData->Distance);
        $this->assertNotEmpty($parser->getActivityDataContainer()->ContinuousData->HeartRate);
        $this->assertNotEmpty($parser->getActivityDataContainer()->ContinuousData->Altitude);
        $this->assertNotEmpty($parser->getActivityDataContainer()->ContinuousData->Latitude);
        $this->assertNotEmpty($parser->getActivityDataContainer()->ContinuousData->Longitude);
    }

    public function testCoordinatesAreExportedForEveryPoint(): void
    {
        $exporter = new Tcx(FakeContext::withDefaultSport(
            new ActivityDetails([
                ActivityDetails::TIMESTAMP => time(),
                ActivityDetails::TIMESTAMP_CREATED => time(),
                ActivityDetails::TIME_IN_SECONDS => 2,
            ], new FakeTranslator()),
            new TrackSeries([
                TrackSeries::TIME => [1, 2],
            ]),
            new RouteSeries([
                RouteSeries::GEOHASHES => ['u0v90z8yh3wr', 'gbsuv7ztqzrm'],
            ])
        ), new FakeTranslator());
        $exporter->createFileWithoutDirectDownload();

        $positions = [];
        foreach (new SimpleXMLElement($exporter->fileContent())->Activities->Activity->Lap->Track->Trackpoint as $trackpoint) {
            $positions[] = [
                round((float) $trackpoint->Position->LatitudeDegrees, 3),
                round((float) $trackpoint->Position->LongitudeDegrees, 3),
            ];
        }

        $this->assertSame([[49.437, 7.769], [48.669, -4.329]], $positions);
    }

    public function testMissingValuesAreOmittedInsteadOfExportedAsEmptyElements(): void
    {
        $context = FakeContext::outdoorContext();
        $context->trackdata()->set(TrackSeries::HEARTRATE, [120, null, 140, 140, 150, 160]);
        $context->route()->set(RouteSeries::ELEVATIONS_ORIGINAL, [0, 105, null, 120, 115, 100]);
        $context->trackdata()->set(TrackSeries::CADENCE, [90, 90, null, 90, 90, 90]);
        $context->trackdata()->set(TrackSeries::POWER, [200, null, 210, 220, 230, 240]);

        $exporter = new Tcx($context, new FakeTranslator());
        $exporter->createFileWithoutDirectDownload();

        $xml = $this->xmlWithNamespace($exporter->fileContent());

        $this->assertSame(['120', '140', '140', '150', '160'], $this->values($xml, '//t:Trackpoint/t:HeartRateBpm/t:Value'));
        $this->assertSame(['0', '105', '120', '115', '100'], $this->values($xml, '//t:Trackpoint/t:AltitudeMeters'));
        $this->assertCount(5, $this->values($xml, '//t:Trackpoint/t:Cadence'));
        $this->assertSame(['200', '210', '220', '230', '240'], $this->values($xml, '//*[local-name()="Watts"]'));
    }

    public function testHeartRatesOfLapsAreIntegers(): void
    {
        $exporter = new Tcx(FakeContext::outdoorContext(), new FakeTranslator());
        $exporter->createFileWithoutDirectDownload();

        $heartRates = $this->values($this->xmlWithNamespace($exporter->fileContent()), '//t:Lap/t:AverageHeartRateBpm/t:Value | //t:Lap/t:MaximumHeartRateBpm/t:Value');

        $this->assertNotEmpty($heartRates);
        $this->assertContainsOnlyInt(array_map(static fn (string $value): int|false => filter_var($value, FILTER_VALIDATE_INT), $heartRates));
    }

    public function testTrackpointElementsAreInTheOrderOfTheSchema(): void
    {
        $exporter = new Tcx(FakeContext::outdoorContext(), new FakeTranslator());
        $exporter->createFileWithoutDirectDownload();

        $names = array_map(
            static fn (SimpleXMLElement $element): string => $element->getName(),
            $this->xmlWithNamespace($exporter->fileContent())->xpath('(//t:Trackpoint)[1]/*') ?: []
        );

        $this->assertSame(['Time', 'Position', 'AltitudeMeters', 'DistanceMeters', 'HeartRateBpm', 'Cadence', 'Extensions'], $names);
    }

    private function xmlWithNamespace(string $content): SimpleXMLElement
    {
        $xml = new SimpleXMLElement($content);
        $xml->registerXPathNamespace('t', 'http://www.garmin.com/xmlschemas/TrainingCenterDatabase/v2');

        return $xml;
    }

    /**
     * @return list<string>
     */
    private function values(SimpleXMLElement $xml, string $xpath): array
    {
        return array_values(array_map(strval(...), $xml->xpath($xpath) ?: []));
    }
}
