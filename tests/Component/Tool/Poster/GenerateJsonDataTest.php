<?php

declare(strict_types=1);

namespace App\Tests\Component\Tool\Poster;

use App\Component\Tool\Poster\GenerateJsonData;
use App\Entity\Account;
use App\Entity\Sport;
use App\Repository\RaceresultRepository;
use App\Repository\TrainingRepository;
use League\Geotools\Coordinate\Coordinate;
use League\Geotools\Geohash\Geohash;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;

#[Group('default')]
final class GenerateJsonDataTest extends TestCase
{
    private const int ACTIVITY_TIME = 1_704_065_400;

    private const string ACTIVITY_FILE = '2023-12-31-233000.json';

    private string $originalTimezone;

    private string $projectDir;

    protected function setUp(): void
    {
        $this->originalTimezone = date_default_timezone_get();
        $this->projectDir = sys_get_temp_dir() . '/poster-json-test-' . bin2hex(random_bytes(8));
        new Filesystem()->mkdir($this->projectDir);
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->originalTimezone);
        new Filesystem()->remove($this->projectDir);
    }

    private function createGenerator(float $distance, bool $withRace = false, ?string $geohashes = ''): GenerateJsonData
    {
        $trainingRepository = $this->createStub(TrainingRepository::class);
        $trainingRepository->method('iteratePosterActivities')
            ->willReturn([
                [
                    'time' => self::ACTIVITY_TIME,
                    's' => 60,
                    'distance' => $distance,
                    'geohashes' => $geohashes,
                ],
            ]);
        $raceRepository = $this->createStub(RaceresultRepository::class);
        $raceRepository->method('findForSportAndYear')
            ->willReturn($withRace ? [
                [
                    0 => [],
                    'time' => self::ACTIVITY_TIME,
                ],
            ] : []);

        return new GenerateJsonData($trainingRepository, $raceRepository, $this->projectDir);
    }

    #[DataProvider('serverTimezones')]
    public function testActivityWithoutGpsTrackIsExportedWithItsLocalTimeAndAnEmptySegment(string $serverTimezone): void
    {
        date_default_timezone_set($serverTimezone);
        $generator = $this->createGenerator(10.0, geohashes: null);

        $generator->createJsonFilesFor($this->createStub(Account::class), $this->createStub(Sport::class), 2024);

        $json = file_get_contents($generator->getPathToJsonFiles() . '/' . self::ACTIVITY_FILE);
        $this->assertIsString($json);
        $this->assertSame([
            'start' => '2023-12-31 23:30:00',
            'end' => '2023-12-31 23:31:00',
            'length' => 10000,
            'segments' => [[]],
        ], json_decode($json, true, flags: JSON_THROW_ON_ERROR));

        $generator->deleteGeneratedFiles();
    }

    #[DataProvider('serverTimezones')]
    public function testRacesAreHighlightedByTheFileOfTheirLocalTime(string $serverTimezone): void
    {
        date_default_timezone_set($serverTimezone);
        $generator = $this->createGenerator(10.0, withRace: true);

        $generator->createJsonFilesFor($this->createStub(Account::class), $this->createStub(Sport::class), 2023);

        $this->assertFileExists($generator->getPathToJsonFiles() . '/' . self::ACTIVITY_FILE);
        $this->assertStringEqualsFile($generator->getPathToJsonFiles() . '/special.params', ' --special ' . self::ACTIVITY_FILE);

        $generator->deleteGeneratedFiles();
    }

    public function testTrackIsSplitWhereTheRecordingWasPaused(): void
    {
        $geohashes = [];
        foreach ([...range(0, 59), ...range(1000, 1059)] as $step) {
            $geohash = new Geohash()->encode(new Coordinate([50.0 + $step * 0.0001, 8.0]), 12);
            $this->assertInstanceOf(Geohash::class, $geohash);
            $geohashes[] = $geohash->getGeohash();
        }

        $generator = $this->createGenerator(1.5, geohashes: implode('|', $geohashes));
        $generator->createJsonFilesFor($this->createStub(Account::class), $this->createStub(Sport::class), 2024);

        $json = file_get_contents($generator->getPathToJsonFiles() . '/' . self::ACTIVITY_FILE);
        $this->assertIsString($json);
        $segments = json_decode($json, true, flags: JSON_THROW_ON_ERROR)['segments'];

        $this->assertCount(2, $segments);
        $this->assertEqualsWithDelta(50.0055, array_last($segments[0])['lat'], 0.0001);
        $this->assertEqualsWithDelta(50.1, $segments[1][0]['lat'], 0.0001);

        $generator->deleteGeneratedFiles();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function serverTimezones(): iterable
    {
        yield 'Berlin' => ['Europe/Berlin'];
        yield 'New York' => ['America/New_York'];
    }

    public function testIndependentJobsForTheSameAccountDoNotShareTheirWorkspaces(): void
    {
        $account = $this->createStub(Account::class);
        $account->method('getId')
            ->willReturn(1);
        $sport = $this->createStub(Sport::class);
        $firstGenerator = $this->createGenerator(10.0, withRace: true);
        $secondGenerator = $this->createGenerator(20.0);

        $firstGenerator->createJsonFilesFor($account, $sport, 2024);
        $secondGenerator->createJsonFilesFor($account, $sport, 2024);

        $first = $firstGenerator->getPathToJsonFiles();
        $second = $secondGenerator->getPathToJsonFiles();
        $this->assertNotSame($first, $second);
        $filename = self::ACTIVITY_FILE;
        $firstJson = file_get_contents($first . '/' . $filename);
        $secondJson = file_get_contents($second . '/' . $filename);
        $this->assertIsString($firstJson);
        $this->assertIsString($secondJson);
        $this->assertStringContainsString('"length":10000', $firstJson);
        $this->assertStringContainsString('"length":20000', $secondJson);
        $this->assertFileExists($first . '/special.params');
        $this->assertFileDoesNotExist($second . '/special.params');

        $firstGenerator->deleteGeneratedFiles();
        $this->assertDirectoryDoesNotExist($first);
        $this->assertFileExists($second . '/' . $filename);

        $secondGenerator->deleteGeneratedFiles();
        $this->assertDirectoryDoesNotExist($second);
    }

    public function testReusingGeneratorForAnotherAccountClearsItsPreviousWorkspace(): void
    {
        $firstAccount = $this->createStub(Account::class);
        $firstAccount->method('getId')
            ->willReturn(1);
        $secondAccount = $this->createStub(Account::class);
        $secondAccount->method('getId')
            ->willReturn(2);
        $sport = $this->createStub(Sport::class);
        $generator = $this->createGenerator(10.0);

        $generator->deleteGeneratedFiles();
        $generator->createJsonFilesFor($firstAccount, $sport, 2024);
        $first = $generator->getPathToJsonFiles();
        $generator->createJsonFilesFor($secondAccount, $sport, 2024);
        $second = $generator->getPathToJsonFiles();

        $this->assertDirectoryDoesNotExist($first);
        $this->assertDirectoryExists($second);
        $this->assertNotSame($first, $second);

        $generator->deleteGeneratedFiles();
        $generator->deleteGeneratedFiles();
        $this->assertDirectoryDoesNotExist($second);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('No poster JSON workspace is active.');
        $generator->getPathToJsonFiles();
    }

    public function testWorkspaceCanBeRemovedAfterARepositoryFailure(): void
    {
        $trainingRepository = $this->createStub(TrainingRepository::class);
        $trainingRepository->method('iteratePosterActivities')
            ->willThrowException(new RuntimeException('Database unavailable.'));
        $generator = new GenerateJsonData(
            $trainingRepository,
            $this->createStub(RaceresultRepository::class),
            $this->projectDir
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Database unavailable.');

        try {
            $generator->createJsonFilesFor($this->createStub(Account::class), $this->createStub(Sport::class), 2024);
        } finally {
            $workspace = $generator->getPathToJsonFiles();
            $this->assertDirectoryExists($workspace);
            $generator->deleteGeneratedFiles();
            $this->assertDirectoryDoesNotExist($workspace);
        }
    }
}
