<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Export\File;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\RouteSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\File\Types;
use Runalyze\Bundle\CoreBundle\Component\Activity\Pause\Pause;
use Runalyze\Bundle\CoreBundle\Component\Date\LocalTime;
use Runalyze\Bundle\CoreBundle\Services\Import\Parser\Fitlog as FitlogParser;
use Runalyze\Bundle\CoreBundle\Services\Import\Parser\Gpx as GpxParser;
use Runalyze\Bundle\CoreBundle\Services\Import\Parser\Tcx as TcxParser;
use Runalyze\Tests\Fake\FakeContext;
use Runalyze\Tests\Fake\FakeTranslator;
use SimpleXMLElement;

#[Group('default')]
final class ExportedTimesTest extends TestCase
{
    private const int DURATION_WITH_PAUSES = 2100;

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

        $this->assertSame('2026-07-01 06:00:00', gmdate('Y-m-d H:i:s', $metadata->getTimestamp()));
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

    /**
     * @param list<array{int, int}> $expectedPauses
     */
    #[DataProvider('importedPauses')]
    public function testImportOfAnExportedFileKeepsPausesAndElapsedTime(int $type, FitlogParser|GpxParser|TcxParser $parser, float $expectedDuration, array $expectedPauses): void
    {
        $parser->setFileContent((string) $this->exportActivityWithPauses($type)->asXML());
        $parser->parse();

        $container = $parser->getActivityDataContainer();
        $container->completeContinuousData();
        $container->completeActivityData();

        $this->assertSame($expectedPauses, array_map(
            static fn (Pause $pause): array => [$pause->getTimeIndex(), (int) $pause->getDuration()],
            $container->Pauses->getElements()
        ));
        $this->assertEquals($expectedDuration, $container->ActivityData->Duration);
        $this->assertEquals(self::DURATION_WITH_PAUSES, $container->ActivityData->ElapsedTime);
    }

    /**
     * GPX and TCX files contain only the gap between two points, so the time until the first point after a pause belongs to the pause.
     *
     * @return iterable<string, array{int, FitlogParser|GpxParser|TcxParser, float, list<array{int, int}>}>
     */
    public static function importedPauses(): iterable
    {
        yield 'GPX' => [Types::GPX, new GpxParser(), 598.0, [[200, 301], [399, 1201]]];
        yield 'TCX' => [Types::TCX, new TcxParser(), 598.0, [[200, 301], [399, 1201]]];
        yield 'FITLOG' => [Types::FITLOG, new FitlogParser(), 600.0, [[200, 300], [400, 1200]]];
    }

    public function testPausesSplitTheTrack(): void
    {
        $this->assertCount(3, $this->exportActivityWithPauses(Types::GPX)->trk->trkseg);

        $laps = $this->exportActivityWithPauses(Types::TCX)->Activities->Activity->Lap;

        $this->assertCount(2, $laps);
        $this->assertCount(2, $laps[0]->Track);
        $this->assertCount(2, $laps[1]->Track);
        $this->assertSame('2026-07-01T18:00:00+02:00', (string) $laps[0]['StartTime']);
        $this->assertSame('2026-07-01T18:10:34+02:00', (string) $laps[1]['StartTime']);
    }

    public function testLapThatBeginsWithAPauseStartsBeforeThePause(): void
    {
        $laps = $this->exportActivity(
            Types::TCX,
            '2026-07-01 18:00:00',
            120,
            'Europe/Berlin',
            [
                TrackSeries::TIME => [0, 300, 301, 600],
                TrackSeries::DISTANCE => [0.0, 0.99, 1.0, 2.0],
                TrackSeries::PAUSES => json_encode([[
                    'time' => 300,
                    'duration' => 60,
                ]]),
            ]
        )->Activities->Activity->Lap;

        $this->assertSame('2026-07-01T18:05:01+02:00', (string) $laps[1]['StartTime']);
        $this->assertSame('2026-07-01T18:06:01+02:00', (string) $laps[1]->Track->Trackpoint[0]->Time);
    }

    private function exportActivityWithPauses(int $type): SimpleXMLElement
    {
        $times = range(0, 600);

        return $this->exportActivity($type, '2026-07-01 18:00:00', 120, 'Europe/Berlin', [
            TrackSeries::TIME => $times,
            TrackSeries::DISTANCE => array_map(static fn (int $time): float => 0.003 * $time, $times),
            TrackSeries::PAUSES => json_encode([
                [
                    'time' => 200,
                    'duration' => 300,
                ],
                [
                    'time' => 400,
                    'duration' => 1200,
                ],
            ]),
        ]);
    }

    private function export(int $type, string $localStart, ?int $offset, string $accountTimezone): SimpleXMLElement
    {
        return $this->exportActivity($type, $localStart, $offset, $accountTimezone, [
            TrackSeries::TIME => [0, 1800],
            TrackSeries::DISTANCE => [0.0, 0.9],
        ]);
    }

    /**
     * @param array<string, mixed> $trackdata
     */
    private function exportActivity(int $type, string $localStart, ?int $offset, string $accountTimezone, array $trackdata): SimpleXMLElement
    {
        $times = $trackdata[TrackSeries::TIME];
        $this->assertIsArray($times);

        $context = FakeContext::withDefaultSport(
            new ActivityDetails([
                ActivityDetails::TIMESTAMP => LocalTime::fromString($localStart)->getTimestamp(),
                ActivityDetails::TIMEZONE_OFFSET => $offset,
                ActivityDetails::TIME_IN_SECONDS => array_last($times),
            ], new FakeTranslator()),
            new TrackSeries($trackdata),
            new RouteSeries([
                RouteSeries::GEOHASHES => array_map(static fn (int $index): string => $index % 2 === 0 ? 'u0v90mey4wr9' : 'u0v90rp9092c', array_keys($times)),
            ]),
            new DateTimeZone($accountTimezone)
        );

        $exporter = Types::get($type, $context, new FakeTranslator());
        $exporter->createFileWithoutDirectDownload();

        return new SimpleXMLElement($exporter->fileContent());
    }
}
