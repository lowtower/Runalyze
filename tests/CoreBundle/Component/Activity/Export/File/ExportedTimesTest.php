<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Export\File;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\File\Types;
use Runalyze\Model\Activity;
use Runalyze\Model\Route;
use Runalyze\Model\Trackdata;
use Runalyze\Parser\Activity\FileType\Fitlog as FitlogParser;
use Runalyze\Parser\Activity\FileType\Gpx as GpxParser;
use Runalyze\Parser\Activity\FileType\Tcx as TcxParser;
use Runalyze\Tests\Fake\FakeContext;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Util\LocalTime;
use SimpleXMLElement;

#[Group('default')]
final class ExportedTimesTest extends TestCase
{
    #[DataProvider('activityTimes')]
    public function testGpxContainsTheActualTimeOfEveryPoint(string $localStart, ?int $offset, string $accountTimezone, string $start, string $end): void
    {
        $points = $this->export(Types::GPX, $localStart, $offset, $accountTimezone)->trk->trkseg->trkpt;

        $this->assertSame($start, (string) $points[0]->time);
        $this->assertSame($end, (string) $points[1]->time);
    }

    #[DataProvider('activityTimes')]
    public function testTcxContainsTheActualTimeOfTheActivityAndEveryPoint(string $localStart, ?int $offset, string $accountTimezone, string $start, string $end): void
    {
        $activity = $this->export(Types::TCX, $localStart, $offset, $accountTimezone)->Activities->Activity;

        $this->assertSame($start, (string) $activity->Id);
        $this->assertSame($start, (string) $activity->Lap[0]['StartTime']);
        $this->assertSame($start, (string) $activity->Lap[0]->Track->Trackpoint[0]->Time);
        $this->assertSame($end, (string) $activity->Lap[0]->Track->Trackpoint[1]->Time);
    }

    #[DataProvider('activityTimes')]
    public function testFitlogContainsTheActualTimeOfTheActivityAndEveryPoint(string $localStart, ?int $offset, string $accountTimezone, string $start, string $end): void
    {
        $activity = $this->export(Types::FITLOG, $localStart, $offset, $accountTimezone)->AthleteLog->Activity;

        $this->assertSame($start, (string) $activity['StartTime']);
        $this->assertSame($start, (string) $activity->Track['StartTime']);
        $this->assertSame($end, new DateTimeImmutable($start)->modify('+' . $activity->Track->pt[1]['tm'] . ' seconds')->format('c'));
    }

    /**
     * @return iterable<string, array{string, int|null, string, string, string}>
     */
    public static function activityTimes(): iterable
    {
        yield 'Berlin in summer' => ['2026-07-01 18:00:00', 120, 'Europe/Berlin', '2026-07-01T18:00:00+02:00', '2026-07-01T18:30:00+02:00'];
        yield 'New York in winter' => ['2026-01-15 18:00:00', -300, 'America/New_York', '2026-01-15T18:00:00-05:00', '2026-01-15T18:30:00-05:00'];
        yield 'abroad' => ['2026-07-01 06:00:00', 330, 'Europe/Berlin', '2026-07-01T06:00:00+05:30', '2026-07-01T06:30:00+05:30'];
        yield 'unknown offset in Berlin' => ['2026-07-01 18:00:00', null, 'Europe/Berlin', '2026-07-01T18:00:00+02:00', '2026-07-01T18:30:00+02:00'];
        yield 'unknown offset in New York' => ['2026-01-15 18:00:00', null, 'America/New_York', '2026-01-15T18:00:00-05:00', '2026-01-15T18:30:00-05:00'];
        yield 'across the start of daylight saving time' => ['2026-03-29 01:45:00', null, 'Europe/Berlin', '2026-03-29T01:45:00+01:00', '2026-03-29T02:15:00+01:00'];
    }

    #[DataProvider('parsers')]
    public function testImportOfAnExportedFileKeepsLocalTimeAndOffset(int $type, FitlogParser|GpxParser|TcxParser $parser): void
    {
        $parser->setFileContent((string) $this->export($type, '2026-07-01 06:00:00', 330, 'Europe/Berlin')->asXML());
        $parser->parse();

        $metadata = $parser->getActivityDataContainer()->Metadata;

        $this->assertSame('2026-07-01 06:00:00', LocalTime::date('Y-m-d H:i:s', $metadata->getTimestamp()));
        $this->assertSame(330, $metadata->getTimezoneOffset());
    }

    /**
     * @return iterable<string, array{int, FitlogParser|GpxParser|TcxParser}>
     */
    public static function parsers(): iterable
    {
        yield 'GPX' => [Types::GPX, new GpxParser()];
        yield 'TCX' => [Types::TCX, new TcxParser()];
        yield 'FITLOG' => [Types::FITLOG, new FitlogParser()];
    }

    private function export(int $type, string $localStart, ?int $offset, string $accountTimezone): SimpleXMLElement
    {
        $context = FakeContext::withDefaultSport(
            new Activity\Entity([
                Activity\Entity::TIMESTAMP => LocalTime::fromString($localStart)->getTimestamp(),
                Activity\Entity::TIMEZONE_OFFSET => $offset,
                Activity\Entity::TIME_IN_SECONDS => 1800,
            ], new FakeTranslator()),
            new Trackdata\Entity([
                Trackdata\Entity::TIME => [0, 1800],
                Trackdata\Entity::DISTANCE => [0.0, 0.9],
            ]),
            new Route\Entity([
                Route\Entity::GEOHASHES => ['u0v90mey4wr9', 'u0v90rp9092c'],
            ]),
            new DateTimeZone($accountTimezone)
        );

        $exporter = Types::get($type, $context, new FakeTranslator());
        $exporter->createFileWithoutDirectDownload();

        return new SimpleXMLElement($exporter->fileContent());
    }
}
