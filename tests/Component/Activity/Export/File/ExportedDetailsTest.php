<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\Export\File;

use App\Component\Activity\Data\ActivityDetails;
use App\Component\Activity\Data\HrvSeries;
use App\Component\Activity\Data\RouteSeries;
use App\Component\Activity\Data\SwimSeries;
use App\Component\Activity\Data\TrackSeries;
use App\Component\Activity\Export\File\Types;
use App\Component\Sport\InternalSport;
use App\Component\Sport\SportDetails;
use App\Services\Import\Data\ActivityDataContainer;
use App\Services\Import\Parser\Fitlog as FitlogParser;
use App\Services\Import\Parser\Gpx as GpxParser;
use App\Services\Import\Parser\Tcx as TcxParser;
use App\Tests\Fake\FakeContext;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use SimpleXMLElement;

#[Group('default')]
final class ExportedDetailsTest extends TestCase
{
    private const string TITLE = 'Köln & zurück <3';

    private const string NOTES = "Rain & wind\nNew <b>shoes</b>";

    #[DataProvider('formatsWithTitle')]
    public function testImportOfAnExportedFileKeepsSportTitleAndNotes(int $type, FitlogParser|GpxParser $parser): void
    {
        $metadata = $this->import($type, $parser)
            ->Metadata;

        $this->assertSame(InternalSport::Running, InternalSport::fromEnglishName($metadata->getSportName()));
        $this->assertSame(self::TITLE, $metadata->getDescription());
        $this->assertSame(self::NOTES, $metadata->getNotes());
    }

    /**
     * @return iterable<string, array{int, FitlogParser|GpxParser}>
     */
    public static function formatsWithTitle(): iterable
    {
        yield 'GPX' => [Types::GPX, new GpxParser()];
        yield 'FITLOG' => [Types::FITLOG, new FitlogParser()];
    }

    public function testImportOfAnExportedTcxFileKeepsSportEnergyAndTheTitleInTheNotes(): void
    {
        $container = $this->import(Types::TCX, new TcxParser());

        $this->assertSame('Running', $container->Metadata->getSportName());
        $this->assertSame(self::TITLE . "\n\n" . self::NOTES, $container->Metadata->getNotes());
        $this->assertSame(100, $container->ActivityData->EnergyConsumption);
    }

    public function testTcxDistributesTheEnergyOverTheLaps(): void
    {
        $laps = $this->export(Types::TCX)->Activities->Activity->Lap;

        $this->assertCount(3, $laps);
        $this->assertSame(['33', '34', '33'], [(string) $laps[0]->Calories, (string) $laps[1]->Calories, (string) $laps[2]->Calories]);
    }

    public function testTcxElementsHaveTheOrderOfTheSchema(): void
    {
        $activity = $this->export(Types::TCX)->Activities->Activity;

        $this->assertSame(['Id', 'Lap', 'Lap', 'Lap', 'Notes'], $this->childNames($activity));
        $this->assertSame(
            ['TotalTimeSeconds', 'DistanceMeters', 'Calories', 'AverageHeartRateBpm', 'MaximumHeartRateBpm', 'Intensity', 'TriggerMethod', 'Track'],
            $this->childNames($activity->Lap[0])
        );
    }

    #[DataProvider('tcxSports')]
    public function testTcxUsesOneOfTheSportsOfTheSchema(InternalSport $sport, string $expected): void
    {
        $activity = $this->export(Types::TCX, new SportDetails(name: 'Any', internalSport: $sport))->Activities->Activity;

        $this->assertSame($expected, (string) $activity['Sport']);
    }

    /**
     * @return iterable<string, array{InternalSport, string}>
     */
    public static function tcxSports(): iterable
    {
        yield 'running' => [InternalSport::Running, 'Running'];
        yield 'cycling' => [InternalSport::Cycling, 'Biking'];
        yield 'e-mountain bike' => [InternalSport::EMtbMountain, 'Biking'];
        yield 'swimming' => [InternalSport::Swimming, 'Other'];
        yield 'without a profile' => [InternalSport::Generic, 'Other'];
    }

    public function testSportsWithoutAProfileKeepTheNameOfTheUser(): void
    {
        $sport = new SportDetails(name: 'Kanu & Kajak');

        $this->assertSame('Kanu & Kajak', (string) $this->export(Types::GPX, $sport)->trk->type);
        $this->assertSame('Kanu & Kajak', (string) $this->export(Types::FITLOG, $sport)->AthleteLog->Activity->Category['Name']);
    }

    #[DataProvider('formats')]
    public function testControlCharactersDoNotBreakTheFile(int $type): void
    {
        $content = (string) $this->export($type, notes: "line\u{0002} with\u{000B} control characters")->asXML();

        $this->assertStringContainsString('line with control characters', $content);
    }

    #[DataProvider('formats')]
    public function testActivityWithoutTitleNotesAndEnergyCanBeExported(int $type): void
    {
        $content = (string) $this->export($type, title: '', notes: null, energy: null)->asXML();

        $this->assertStringNotContainsString(self::TITLE, $content);
        $this->assertStringContainsString('120', $content);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function formats(): iterable
    {
        yield 'GPX' => [Types::GPX];
        yield 'TCX' => [Types::TCX];
        yield 'FITLOG' => [Types::FITLOG];
    }

    private function import(int $type, FitlogParser|GpxParser|TcxParser $parser): ActivityDataContainer
    {
        $parser->setFileContent((string) $this->export($type)->asXML());
        $parser->parse();

        return $parser->getActivityDataContainer();
    }

    private function export(
        int $type,
        SportDetails $sport = new SportDetails(name: 'Laufen', internalSport: InternalSport::Running),
        string $title = self::TITLE,
        ?string $notes = self::NOTES,
        ?int $energy = 100
    ): SimpleXMLElement {
        $context = new FakeContext(
            new ActivityDetails([
                ActivityDetails::TIMESTAMP => 1800000000,
                ActivityDetails::TIME_IN_SECONDS => 900,
                ActivityDetails::TITLE => $title,
                ActivityDetails::NOTES => $notes,
                ActivityDetails::ENERGY => $energy,
            ], new FakeTranslator()),
            new TrackSeries([
                TrackSeries::TIME => [0, 300, 600, 900],
                TrackSeries::DISTANCE => [0.0, 1.0, 2.0, 3.0],
                TrackSeries::HEARTRATE => [120, 130, 140, 150],
            ]),
            new SwimSeries([]),
            new RouteSeries([
                RouteSeries::GEOHASHES => ['u0v90mey4wr9', 'u0v90rp9092c', 'u0v90mey4wr9', 'u0v90rp9092c'],
            ]),
            new HrvSeries([]),
            $sport
        );

        $exporter = Types::get($type, $context, new FakeTranslator());
        $exporter->createFileWithoutDirectDownload();

        return new SimpleXMLElement($exporter->fileContent());
    }

    /**
     * @return list<string>
     */
    private function childNames(SimpleXMLElement $element): array
    {
        $names = [];

        foreach ($element->children() as $child) {
            $names[] = $child->getName();
        }

        return $names;
    }
}
