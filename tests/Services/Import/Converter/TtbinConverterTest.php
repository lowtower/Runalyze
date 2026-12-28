<?php

declare(strict_types=1);

namespace App\Tests\Services\Import\Converter;

use App\Services\Import\Converter\TtbinConverter;
use App\Services\Import\Exception\InstallationSpecificException;
use App\Services\Import\Exception\UnexpectedContentException;
use App\Services\Import\Parser\Tcx;
use App\Tests\Services\Import\Parser\AbstractActivityParserTestCase;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Filesystem\Filesystem;

#[Group('import')]
final class TtbinConverterTest extends AbstractActivityParserTestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/ttbin-converter-' . bin2hex(random_bytes(8));
        new Filesystem()->mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);

        parent::tearDown();
    }

    public function testRunWithGps(): void
    {
        $this->import('Running.ttbin');

        $this->assertSame('2015-05-31 09:10:54', gmdate('Y-m-d H:i:s', $this->Container->Metadata->getTimestamp()));
        $this->assertSame('Running', $this->Container->Metadata->getSportName());
        $this->assertSame('TomTom GPS Sport Watch', $this->Container->Metadata->getCreatorDetails());
        $this->assertEqualsWithDelta(5176, $this->Container->ActivityData->Duration, 1);
        $this->assertEqualsWithDelta(12.51, $this->Container->ActivityData->Distance, 0.01);
        $this->assertEqualsWithDelta(150, $this->Container->ActivityData->AvgHeartRate, 1);
        $this->assertSame(172, $this->Container->ActivityData->MaxHeartRate);
        $this->assertCount(21, $this->Container->Pauses);
        $this->assertEqualsWithDelta(51.20222, $this->Container->ContinuousData->Latitude[0], 0.00001);
        $this->assertEqualsWithDelta(7.16632, $this->Container->ContinuousData->Longitude[0], 0.00001);
    }

    public function testTreadmillRunWithoutGps(): void
    {
        $this->import('Treadmill.ttbin');

        $this->assertSame('2015-09-21 16:45:02', gmdate('Y-m-d H:i:s', $this->Container->Metadata->getTimestamp()));
        $this->assertSame('Running', $this->Container->Metadata->getSportName());
        $this->assertEqualsWithDelta(3611, $this->Container->ActivityData->Duration, 1);
        $this->assertEqualsWithDelta(7.02, $this->Container->ActivityData->Distance, 0.01);
        $this->assertEqualsWithDelta(159, $this->Container->ActivityData->AvgHeartRate, 1);
        $this->assertSame(184, $this->Container->ActivityData->MaxHeartRate);
        $this->assertCount(25, $this->Container->Rounds);
        $this->assertEmpty($this->Container->ContinuousData->Latitude);
    }

    public function testMissingConverterIsReported(): void
    {
        $this->expectException(InstallationSpecificException::class);
        $this->expectExceptionMessageIsOrContains('The converter "/missing/ttbincnv" for *.ttbin files is not installed.');

        new TtbinConverter('/missing/ttbincnv')->convertFile($this->copyTestFile('Running.ttbin'));
    }

    public function testConverterThatCannotBeExecutedIsReported(): void
    {
        $converter = $this->directory . '/ttbincnv';
        new Filesystem()->dumpFile($converter, <<<'SH'
            #!/bin/sh
            echo "$0: version 'CURL_OPENSSL_3' not found" >&2
            exit 1
            SH);
        new Filesystem()->chmod($converter, 0o755);

        $this->expectException(InstallationSpecificException::class);
        $this->expectExceptionMessageIsOrContains("version 'CURL_OPENSSL_3' not found");

        new TtbinConverter($converter)->convertFile($this->copyTestFile('Running.ttbin'));
    }

    public function testFileInAnotherFormatIsRejected(): void
    {
        $path = $this->directory . '/activity.ttbin';
        new Filesystem()->dumpFile($path, '<gpx></gpx>');

        try {
            new TtbinConverter($_SERVER['TTBIN_PATH'])->convertFile($path);
            $this->fail('The file has been accepted.');
        } catch (UnexpectedContentException) {
            $this->assertFileDoesNotExist($path . '.tcx');
        }
    }

    private function import(string $fileName): void
    {
        $convertedFile = new TtbinConverter($_SERVER['TTBIN_PATH'])->convertFile($this->copyTestFile($fileName));

        $this->parseFileContent(new Tcx(), new Filesystem()->readFile($convertedFile));
    }

    private function copyTestFile(string $fileName): string
    {
        $path = $this->directory . '/' . $fileName;
        new Filesystem()->copy($this->pathToTestFiles() . 'ttbin/' . $fileName, $path);

        return $path;
    }
}
