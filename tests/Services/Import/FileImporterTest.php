<?php

declare(strict_types=1);

namespace App\Tests\Services\Import;

use App\Services\Import\Converter\FitConverter;
use App\Services\Import\Converter\TtbinConverter;
use App\Services\Import\Exception\DamagedFileException;
use App\Services\Import\Exception\UnsupportedFileException;
use App\Services\Import\FileImporter;
use DateMalformedStringException;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use ZipArchive;

final class FileImporterTest extends \PHPUnit\Framework\TestCase
{
    protected FileImporter $Importer;

    protected function setUp(): void
    {
        $this->Importer = $this->createImporter();
    }

    private function createImporter(LoggerInterface $logger = new NullLogger()): FileImporter
    {
        $importer = new FileImporter(
            new FitConverter('', '', $_SERVER['FIT_DECODER_PATH']),
            new TtbinConverter($_SERVER['TTBIN_PATH']),
            logger: $logger
        );
        $importer->disableFileDeletion();

        return $importer;
    }

    protected function setLoggerToImporter(): TestHandler
    {
        $handler = new TestHandler();

        $this->Importer = $this->createImporter(new Logger('test', [$handler]));

        return $handler;
    }

    public function testSupportedFileExtensions(): void
    {
        $this->assertContains('zip', $this->Importer->getSupportedFileExtensions());
    }

    public function testThatSingleFailedImportIsLogged(): void
    {
        $handler = $this->setLoggerToImporter();
        $results = $this->Importer->importSingleFile('idontexist.foo');

        $this->assertCount(1, $results);
        $this->assertSame(0, $results->getTotalNumberOfActivities());
        $this->assertTrue($results[0]->isFailed());

        $this->assertTrue($handler->hasErrorThatContains('idontexist.foo'));
    }

    #[Group('default')]
    public function testFailedUploadsWithTheSameNameAreRetainedSeparately(): void
    {
        $filesystem = new Filesystem();
        $directory = sys_get_temp_dir() . '/failed-imports-' . bin2hex(random_bytes(8));
        $importer = new FileImporter(
            new FitConverter('', '', $_SERVER['FIT_DECODER_PATH']),
            new TtbinConverter(''),
            $directory . '/failed'
        );

        try {
            foreach (['first', 'second'] as $account) {
                $path = $directory . '/' . $account . '/activity.unknown';
                $filesystem->dumpFile($path, $account);
                $result = $importer->importSingleFile($path);
                $this->assertTrue($result[0]->isFailed());
                $this->assertFileDoesNotExist($path);
            }

            $files = glob($directory . '/failed/*/activity.unknown') ?: [];
            $this->assertCount(2, $files);
            $this->assertEqualsCanonicalizing(['first', 'second'], array_map(file_get_contents(...), $files));
        } finally {
            $filesystem->remove($directory);
        }
    }

    #[Group('default')]
    public function testPauseDetectionCanBeDeactivated(): void
    {
        $file = __DIR__ . '/../../testfiles/tcx/Wrong-time-zone-by-polar.tcx';

        $this->assertCount(4, $this->Importer->importSingleFile($file)[0]->getContainer(0)->Pauses);
        $this->assertCount(0, $this->Importer->importSingleFile($file, false)[0]->getContainer(0)->Pauses);
        $this->assertCount(4, $this->Importer->importFiles([$file])[0]->getContainer(0)->Pauses);
        $this->assertCount(0, $this->Importer->importFiles([$file], false)[0]->getContainer(0)->Pauses);
    }

    public function testMultipleNonExistingFiles(): void
    {
        $handler = $this->setLoggerToImporter();
        $results = $this->Importer->importFiles([
            'none.fit',
            'foobar.zip',
            'test.csv',
        ]);

        $this->assertCount(3, $results);
        $this->assertSame(0, $results->getTotalNumberOfActivities());
        $this->assertTrue($results[0]->isFailed());
        $this->assertTrue($results[1]->isFailed());
        $this->assertTrue($results[2]->isFailed());

        $this->assertTrue($handler->hasErrorThatContains('none.fit'));
        $this->assertTrue($handler->hasErrorThatContains('foobar.zip'));
        $this->assertTrue($handler->hasErrorThatContains('test.csv'));
    }

    public function testMergingHrmAndGpx(): void
    {
        $results = $this->Importer->importFiles([
            __DIR__ . '/../../testfiles/hrm/12010401.gpx',
            __DIR__ . '/../../testfiles/hrm/12010401.hrm',
        ]);

        $this->assertCount(1, $results);
        $this->assertSame(1, $results->getTotalNumberOfActivities());

        $this->assertSame([
            __DIR__ . '/../../testfiles/hrm/12010401.hrm',
            __DIR__ . '/../../testfiles/hrm/12010401.gpx',
        ], $results[0]->getSourceFileNames());

        $container = $results[0]->getContainer(0);

        $this->assertNotEmpty($container->ContinuousData->Latitude);
        $this->assertNotEmpty($container->ContinuousData->Longitude);
        $this->assertNotEmpty($container->ContinuousData->HeartRate);
        $this->assertNotEmpty($container->ContinuousData->Time);
    }

    #[Group('import')]
    public function testImportsAllFitSessions(): void
    {
        $path = sys_get_temp_dir() . '/runalyze_import_' . uniqid('', true) . '.fit';
        copy(__DIR__ . '/../../testfiles/fit/Multisession.fit', $path);

        try {
            $results = $this->Importer->importSingleFile($path);

            $this->assertCount(1, $results);
            $this->assertFalse($results[0]->isFailed());
            $this->assertSame(2, $results->getTotalNumberOfActivities());
            $this->assertEqualsWithDelta(4.111, $results[0]->getContainer(0)->ActivityData->Distance, 0.001);
            $this->assertEqualsWithDelta(3.746, $results[0]->getContainer(1)->ActivityData->Distance, 0.001);
        } finally {
            unlink($path);
            if (is_file($path . 'temp')) {
                unlink($path . 'temp');
            }
        }
    }

    #[Group('import')]
    #[DataProvider('provideXmlFiles')]
    public function testImportsRecognizedXmlFormats(string $fixture, float $distance): void
    {
        $path = __DIR__ . '/../../testfiles/' . $fixture;
        $results = $this->Importer->importSingleFile($path);

        $this->assertCount(1, $results);
        $this->assertFalse($results[0]->isFailed());
        $this->assertSame(1, $results->getTotalNumberOfActivities());

        $container = $results[0]->getContainer(0);
        $this->assertEqualsWithDelta($distance, $container->ActivityData->Distance, 0.001);
        $this->assertSame(basename($fixture), $container->Metadata->getUploadedFilename());
    }

    /**
     * @return iterable<string, array{string, float}>
     */
    public static function provideXmlFiles(): iterable
    {
        yield 'Polar' => ['xml/Polar.xml', 6.6];
        yield 'Suunto' => ['xml/Suunto-Ambit-reduced.xml', 0.264];
    }

    #[Group('import')]
    public function testRejectsRunningAheadXml(): void
    {
        $path = sys_get_temp_dir() . '/runalyze_import_' . uniqid('', true) . '.xml';
        $handler = $this->setLoggerToImporter();
        file_put_contents($path, '<RunningAHEADLog/>');

        try {
            $results = $this->Importer->importSingleFile($path);

            $this->assertCount(1, $results);
            $this->assertSame(0, $results->getTotalNumberOfActivities());
            $this->assertTrue($results[0]->isFailed());
            $exception = $results[0]->getException();
            $this->assertInstanceOf(UnsupportedFileException::class, $exception);
            $this->assertSame('Support for xml-files from RunningAHEAD has been dropped.', $exception->getMessage());
            $this->assertTrue($handler->hasErrorThatContains(basename($path)));
        } finally {
            unlink($path);
        }
    }

    #[Group('import')]
    public function testMixedZipKeepsTheOriginalWhenTheFirstEntrySucceeds(): void
    {
        $filesystem = new Filesystem();
        $directory = sys_get_temp_dir() . '/mixed-zip-' . bin2hex(random_bytes(8));
        $filesystem->mkdir($directory);
        $path = $directory . '/mixed.zip';
        $importer = new FileImporter(
            new FitConverter('', '', $_SERVER['FIT_DECODER_PATH']),
            new TtbinConverter(''),
            $directory . '/failed'
        );

        try {
            $archive = new ZipArchive();
            $this->assertTrue($archive->open($path, ZipArchive::CREATE));
            $this->assertTrue($archive->addFile(__DIR__ . '/../../testfiles/gpx/standard.gpx', 'route.gpx'));
            $this->assertTrue($archive->addFromString('empty.gpx', ''));
            $this->assertTrue($archive->close());

            $results = $importer->importSingleFile($path);

            $this->assertFalse($results[0]->isFailed());
            $this->assertTrue($results[1]->isFailed());
            $this->assertCount(1, glob($directory . '/failed/*/mixed.zip') ?: []);
            $this->assertSame([], glob($path . '*'));
        } finally {
            $filesystem->remove($directory);
        }
    }

    #[Group('import')]
    #[TestWith(['fit/Fenix-2.fit', 'Fenix-2.fit'])]
    #[TestWith(['ttbin/Running.ttbin', 'Running.ttbin'])]
    #[TestWith(['kmz/Baechenstock.kmz', 'Baechenstock.kmz'])]
    #[TestWith(['gpx/standard.gpx', 'standard.gpx'])]
    public function testActivityKeepsTheNameOfTheUploadedFile(string $fixture, string $uploadedName): void
    {
        $filesystem = new Filesystem();
        $directory = sys_get_temp_dir() . '/uploaded-name-' . bin2hex(random_bytes(8));
        $archivePath = $directory . '/activities.zip';
        $filesystem->copy(__DIR__ . '/../../testfiles/' . $fixture, $directory . '/' . $uploadedName);

        try {
            $archive = new ZipArchive();
            $this->assertTrue($archive->open($archivePath, ZipArchive::CREATE | ZipArchive::EXCL));
            $this->assertTrue($archive->addFile($directory . '/' . $uploadedName, $uploadedName));
            $this->assertTrue($archive->close());

            foreach ([$directory . '/' . $uploadedName, $archivePath] as $path) {
                $results = $this->Importer->importSingleFile($path);

                $this->assertNull($results[0]->getException());
                $this->assertSame($uploadedName, $results[0]->getContainer(0)->Metadata->getUploadedFilename());
            }
        } finally {
            $filesystem->remove($directory);
        }
    }

    #[Group('import')]
    public function testImportsZipWithFitAndGpx(): void
    {
        $directory = sys_get_temp_dir() . '/runalyze_import_' . uniqid('', true);
        $filesystem = new Filesystem();
        $filesystem->mkdir($directory);

        $path = $directory . '/activities.zip';

        try {
            $archive = new ZipArchive();
            $this->assertTrue($archive->open($path, ZipArchive::CREATE | ZipArchive::EXCL));
            $this->assertTrue($archive->addFile(__DIR__ . '/../../testfiles/fit/Multisession.fit', 'activity.fit'));
            $this->assertTrue($archive->addFile(__DIR__ . '/../../testfiles/gpx/standard.gpx', 'route.gpx'));
            $this->assertTrue($archive->close());
            $this->Importer->disableFileDeletion(false);

            $results = $this->Importer->importSingleFile($path);

            $this->assertCount(2, $results);
            $this->assertSame(3, $results->getTotalNumberOfActivities());
            $this->assertFalse($results[0]->isFailed());
            $this->assertFalse($results[1]->isFailed());
            $this->assertSame(2, $results[0]->getNumberOfActivities());
            $this->assertSame(1, $results[1]->getNumberOfActivities());
            $this->assertSame($path, $results[0]->getOriginalFileName());
            $this->assertSame($path, $results[1]->getOriginalFileName());
            $this->assertSame($path . '.activity.fittemp', $results[0]->getFileName());
            $this->assertSame($path . '.route.gpx', $results[1]->getFileName());
            $this->assertFileDoesNotExist($path);
            $this->assertFileDoesNotExist($path . '.activity.fit');
            $this->assertFileDoesNotExist($path . '.activity.fittemp');
            $this->assertFileDoesNotExist($path . '.route.gpx');
        } finally {
            $filesystem->remove($directory);
        }
    }

    #[Group('import')]
    public function testDamagedFileDoesNotStopTheImportOfOtherFiles(): void
    {
        $directory = sys_get_temp_dir() . '/damaged-import-' . bin2hex(random_bytes(8));
        $filesystem = new Filesystem();
        $testFiles = __DIR__ . '/../../testfiles';
        $tcx = (string) file_get_contents($testFiles . '/tcx/Dakota.tcx');
        $damagedTcx = (string) preg_replace('~<Time>[^<]*</Time>~', '<Time>2020-13-45T99:99:99Z</Time>', $tcx);
        $this->assertNotSame($tcx, $damagedTcx);
        $filesystem->dumpFile($directory . '/damaged.tcx', $damagedTcx);
        $filesystem->copy($testFiles . '/gpx/standard.gpx', $directory . '/valid.gpx');

        try {
            $results = $this->Importer->importFiles([$directory . '/damaged.tcx', $directory . '/valid.gpx']);

            $this->assertInstanceOf(DamagedFileException::class, $results[0]->getException());
            $this->assertSame('The file is damaged or contains invalid values.', $results[0]->getException()->getMessage());
            $this->assertInstanceOf(DateMalformedStringException::class, $results[0]->getException()->getPrevious());
            $this->assertFalse($results[1]->isFailed());
            $this->assertSame(1, $results->getTotalNumberOfActivities());
        } finally {
            $filesystem->remove($directory);
        }
    }

    #[Group('import')]
    public function testRejectsTooLargeFilesBeforeReadingThem(): void
    {
        $path = sys_get_temp_dir() . '/large-' . bin2hex(random_bytes(8)) . '.gpx';
        $file = fopen($path, 'wb');
        $this->assertIsResource($file);
        ftruncate($file, 104_857_601);
        fclose($file);

        try {
            $results = $this->Importer->importSingleFile($path);

            $this->assertSame('The file is too large.', $results[0]->getException()?->getMessage());
        } finally {
            unlink($path);
        }
    }

    #[Group('default')]
    public function testImportSucceedsIfTheUploadedFileCannotBeRemoved(): void
    {
        $handler = new TestHandler();
        $filesystem = $this->createStub(Filesystem::class);
        $filesystem->method('remove')->willThrowException(new IOException('Permission denied'));
        $importer = $this->importerWith($handler, $filesystem);

        $results = $importer->importSingleFile(__DIR__ . '/../../testfiles/gpx/standard.gpx');

        $this->assertSame(1, $results->getTotalNumberOfActivities());
        $this->assertTrue($handler->hasWarningThatContains('Imported file could not be removed.'));
    }

    #[Group('default')]
    public function testFailedImportIsReportedIfTheFileCannotBeKept(): void
    {
        $handler = new TestHandler();
        $filesystem = $this->createStub(Filesystem::class);
        $filesystem->method('rename')->willThrowException(new IOException('Permission denied'));
        $importer = $this->importerWith($handler, $filesystem, '/failed');

        $results = $importer->importSingleFile(__FILE__);

        $this->assertTrue($results[0]->isFailed());
        $this->assertTrue($handler->hasWarningThatContains('File cannot be renamed.'));
        $this->assertFileExists(__FILE__);
    }

    private function importerWith(TestHandler $handler, Filesystem $filesystem, ?string $directoryForFailedImports = null): FileImporter
    {
        return new FileImporter(
            new FitConverter('', '', $_SERVER['FIT_DECODER_PATH']),
            new TtbinConverter(''),
            $directoryForFailedImports,
            new Logger('test', [$handler]),
            $filesystem
        );
    }
}
