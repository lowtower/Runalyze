<?php

declare(strict_types=1);

namespace App\Tests\Services\Import\Converter;

use App\Services\Import\Converter\FitConverter;
use App\Services\Import\Data\ActivityDataContainer;
use App\Services\Import\Exception\InstallationSpecificException;
use App\Services\Import\Exception\ParserException;
use App\Services\Import\Parser\Fit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

#[Group('import')]
final class FitConverterTest extends TestCase
{
    private const string PROJECT_DIRECTORY = __DIR__ . '/../../../..';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/fit-converter-' . bin2hex(random_bytes(8));
        new Filesystem()->mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    #[DataProvider('provideTestFiles')]
    public function testPerlFallbackReadsTheSameActivities(string $fileName): void
    {
        $this->assertEquals(
            $this->import($fileName, $_SERVER['FIT_DECODER_PATH']),
            $this->import($fileName, '')
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideTestFiles(): iterable
    {
        yield 'compressed timestamps' => ['FR70-intervals.fit'];
        yield 'developer fields' => ['FR920xt-with-Stryd.fit'];
        yield 'lactate threshold and heart rate zones' => ['FR630-with-lth.fit'];
        yield 'performance condition' => ['FR735XT-with-performance-condition.fit'];
        yield 'pool swimming' => ['swim-25m-lane.fit'];
        yield 'cycling' => ['IPBike-cadence.fit'];
        yield 'several sessions' => ['multisport-triathlon-fenix3.fit'];
        yield 'RR intervals' => ['HRV-example.fit'];
    }

    public function testMissingDecoderIsReported(): void
    {
        $this->expectException(InstallationSpecificException::class);
        $this->expectExceptionMessageIsOrContains('The FIT decoder "/missing/fit-decoder" is not installed.');

        $this->import('Standard.fit', '/missing/fit-decoder');
    }

    public function testPerlWarningPointsToTheImportGuide(): void
    {
        $script = $this->directory . '/warning.pl';
        file_put_contents($script, 'print "perl: warning: Setting locale failed.\\n";');
        $converter = new FitConverter('/usr/bin/perl', $script, '');

        $this->expectException(InstallationSpecificException::class);
        $this->expectExceptionMessageIsOrContains('https://github.com/lowtower/Runalyze/wiki/Troubleshooting#an-import-fails-or-data-is-missing');

        $converter->convertFile($this->directory . '/activity.fit');
    }

    public function testFileInAnotherFormatIsRejected(): void
    {
        $path = $this->directory . '/activity.fit';
        file_put_contents($path, '<gpx></gpx>');

        try {
            $this->createConverter($_SERVER['FIT_DECODER_PATH'])->convertFile($path);
            $this->fail('The file has been accepted.');
        } catch (ParserException) {
            $this->assertFileDoesNotExist($path . 'temp');
        }
    }

    /**
     * @return list<ActivityDataContainer>
     */
    private function import(string $fileName, string $pathToFitDecoder): array
    {
        $path = $this->directory . '/' . $fileName;
        copy(self::PROJECT_DIRECTORY . '/tests/testfiles/fit/' . $fileName, $path);

        $parser = new Fit();
        $parser->setFileName($this->createConverter($pathToFitDecoder)->convertFile($path));
        $parser->parse();

        return array_map($parser->getActivityDataContainer(...), range(0, $parser->getNumberOfActivities() - 1));
    }

    private function createConverter(string $pathToFitDecoder): FitConverter
    {
        return new FitConverter('/usr/bin/perl', self::PROJECT_DIRECTORY . '/tools/perl/fittorunalyze.pl', $pathToFitDecoder);
    }
}
