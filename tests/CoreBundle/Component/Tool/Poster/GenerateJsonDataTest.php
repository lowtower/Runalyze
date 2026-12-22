<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Tool\Poster;

use LogicException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Tool\Poster\GenerateJsonData;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Repository\RaceresultRepository;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;

#[Group('default')]
final class GenerateJsonDataTest extends TestCase
{
    private const int ACTIVITY_TIME = 1_704_110_400;

    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir() . '/poster-json-test-' . bin2hex(random_bytes(8));
        new Filesystem()->mkdir($this->projectDir);
    }

    protected function tearDown(): void
    {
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

    public function testActivityWithoutGpsTrackIsExportedWithAnEmptySegment(): void
    {
        $generator = $this->createGenerator(10.0, geohashes: null);

        $generator->createJsonFilesFor($this->createStub(Account::class), $this->createStub(Sport::class), 2024);

        $json = file_get_contents($generator->getPathToJsonFiles() . '/' . date('Y-m-d-His', self::ACTIVITY_TIME) . '.json');
        $this->assertIsString($json);
        $this->assertSame([
            'start' => date('Y-m-d H:i:s', self::ACTIVITY_TIME),
            'end' => date('Y-m-d H:i:s', self::ACTIVITY_TIME + 60),
            'length' => 10000,
            'segments' => [[]],
        ], json_decode($json, true, flags: JSON_THROW_ON_ERROR));

        $generator->deleteGeneratedFiles();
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
        $filename = date('Y-m-d-His', self::ACTIVITY_TIME) . '.json';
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
