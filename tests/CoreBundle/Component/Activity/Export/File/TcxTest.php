<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Export\File;

use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\File\Tcx;
use Runalyze\Model\Activity;
use Runalyze\Model\Route;
use Runalyze\Model\Trackdata;
use Runalyze\Parser\Activity\FileType\Tcx as TcxParser;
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
            new Activity\Entity([
                Activity\Entity::TIMESTAMP => time(),
                Activity\Entity::TIMESTAMP_CREATED => time(),
                Activity\Entity::TIME_IN_SECONDS => 600,
            ], new FakeTranslator()),
            new Trackdata\Entity([
                Trackdata\Entity::TIME => [100, 200, 300, 400, 500, 600],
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
            new Activity\Entity([
                Activity\Entity::TIMESTAMP => time(),
                Activity\Entity::TIMESTAMP_CREATED => time(),
                Activity\Entity::TIME_IN_SECONDS => 600,
            ], new FakeTranslator()),
            new Trackdata\Entity([
                Trackdata\Entity::TIME => [100, 200, 300, 400, 500, 600],
                Trackdata\Entity::HEARTRATE => [120, 130, 140, 140, 150, 160],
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
            new Activity\Entity([
                Activity\Entity::TIMESTAMP => time(),
                Activity\Entity::TIMESTAMP_CREATED => time(),
                Activity\Entity::TIME_IN_SECONDS => 600,
            ], new FakeTranslator()),
            new Trackdata\Entity([
                Trackdata\Entity::TIME => [100, 200, 300, 400, 500, 600],
                Trackdata\Entity::HEARTRATE => [120, 130, 140, 140, 150, 160],
                Trackdata\Entity::DISTANCE => [0.4, 0.8, 1.2, 1.6, 2.0, 2.4],
                Trackdata\Entity::CADENCE => [90, 90, 90, 90, 90, 90],
                Trackdata\Entity::POWER => [100, 150, 150, 200, 150, 100],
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
            new Activity\Entity([
                Activity\Entity::TIMESTAMP => time(),
                Activity\Entity::TIMESTAMP_CREATED => time(),
                Activity\Entity::TIME_IN_SECONDS => 600,
            ], new FakeTranslator()),
            new Trackdata\Entity([
                Trackdata\Entity::TIME => [100, 200, 300, 400, 500, 600],
                Trackdata\Entity::HEARTRATE => [120, 130, 140, 140, 150, 160],
            ]),
            new Route\Entity([
                Route\Entity::ELEVATIONS_ORIGINAL => [230, 235, 232, 235, 225, 230],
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
            new Activity\Entity([
                Activity\Entity::TIMESTAMP => time(),
                Activity\Entity::TIMESTAMP_CREATED => time(),
                Activity\Entity::TIME_IN_SECONDS => 2,
            ], new FakeTranslator()),
            new Trackdata\Entity([
                Trackdata\Entity::TIME => [1, 2],
            ]),
            new Route\Entity([
                Route\Entity::GEOHASHES => ['u0v90z8yh3wr', 'gbsuv7ztqzrm'],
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
}
