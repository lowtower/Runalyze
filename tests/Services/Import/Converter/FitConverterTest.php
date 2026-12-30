<?php

declare(strict_types=1);

namespace App\Tests\Services\Import\Converter;

use App\Services\Import\Converter\FitConverter;
use App\Services\Import\Exception\InstallationSpecificException;
use App\Services\Import\Exception\ParserException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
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
    public function testDecoderPreservesMessageAndRecordCounts(string $fileName, int $messages, int $records): void
    {
        $path = $this->copyTestFile($fileName);
        $output = $this->createConverter($_SERVER['FIT_DECODER_PATH'])->convertFile($path);
        $contents = new Filesystem()->readFile($output);

        $this->assertStringStartsWith("SUCCESS\n", $contents);
        $this->assertSame($messages, preg_match_all('/^= TYPE=\d+ (?:NAME=\S+ )?NUMBER=\d+$/m', $contents));
        $this->assertSame($records, substr_count($contents, 'NAME=record NUMBER=20'));
    }

    /**
     * These counts were identical with both decoders before the Perl reader was removed.
     *
     * @return iterable<string, array{string, int, int}>
     */
    public static function provideTestFiles(): iterable
    {
        yield 'FR265-with-self-evaluation.fit' => ['FR265-with-self-evaluation.fit', 8807, 2725];
        yield 'FR630-with-lth.fit' => ['FR630-with-lth.fit', 1689, 821];
        yield 'FR70-intervals.fit' => ['FR70-intervals.fit', 652, 633];
        yield 'FR735XT-with-performance-condition.fit' => ['FR735XT-with-performance-condition.fit', 2778, 2652];
        yield 'FR920-additional-start-events.fit' => ['FR920-additional-start-events.fit', 11806, 1630];
        yield 'FR920xt-with-Stryd.fit' => ['FR920xt-with-Stryd.fit', 1967, 1932];
        yield 'FR920xt-with-runscribe-plus.fit' => ['FR920xt-with-runscribe-plus.fit', 1316, 1272];
        yield 'Fenix-2-negative-times.fit' => ['Fenix-2-negative-times.fit', 9252, 9227];
        yield 'Fenix-2-pauses.fit' => ['Fenix-2-pauses.fit', 2841, 2810];
        yield 'Fenix-2.fit' => ['Fenix-2.fit', 992, 974];
        yield 'Fenix-3-with-empty-runscribe.fit' => ['Fenix-3-with-empty-runscribe.fit', 4394, 1828];
        yield 'Fenix-3-with-inactive-Moxy.fit' => ['Fenix-3-with-inactive-Moxy.fit', 1450, 1402];
        yield 'Fenix-3-with-runscribe-v1-38.fit' => ['Fenix-3-with-runscribe-v1-38.fit', 5884, 2773];
        yield 'HRV-example.fit' => ['HRV-example.fit', 191, 44];
        yield 'IPBike-cadence.fit' => ['IPBike-cadence.fit', 6066, 6046];
        yield 'Multisession-stop-after-transition.fit' => ['Multisession-stop-after-transition.fit', 1413, 1287];
        yield 'Multisession.fit' => ['Multisession.fit', 611, 491];
        yield 'One-second-jump-to-past.fit' => ['One-second-jump-to-past.fit', 1884, 1863];
        yield 'Standard.fit' => ['Standard.fit', 949, 872];
        yield 'Suunto-Ambit-3-Peak-without-final-lap.fit' => ['Suunto-Ambit-3-Peak-without-final-lap.fit', 14768, 9795];
        yield 'Zwift-bad-training-effect.fit' => ['Zwift-bad-training-effect.fit', 2771, 2764];
        yield 'garmin-runPower-2.fit' => ['garmin-runPower-2.fit', 4770, 2284];
        yield 'garmin-runPower.fit' => ['garmin-runPower.fit', 8305, 8109];
        yield 'hr-only-zeros.fit' => ['hr-only-zeros.fit', 2730, 2713];
        yield 'invalid-altitude-and-empty-record-at-end.fit' => ['invalid-altitude-and-empty-record-at-end.fit', 4730, 4715];
        yield 'moxy-2sensors.fit' => ['moxy-2sensors.fit', 120, 84];
        yield 'moxy-float.fit' => ['moxy-float.fit', 203, 179];
        yield 'moxy-fr735.fit' => ['moxy-fr735.fit', 48, 15];
        yield 'multisport-triathlon-fenix3.fit' => ['multisport-triathlon-fenix3.fit', 1716, 1581];
        yield 'osynce-stop-bug.fit' => ['osynce-stop-bug.fit', 2855, 2827];
        yield 'support-001885-rs-pronation.fit' => ['support-001885-rs-pronation.fit', 7567, 7472];
        yield 'swim-25m-lane.fit' => ['swim-25m-lane.fit', 205, 78];
        yield 'swim-fenix-50m.fit' => ['swim-fenix-50m.fit', 141, 41];
        yield 'swim-outdoor.fit' => ['swim-outdoor.fit', 1565, 914];
        yield 'swim-pool-via-iq.fit' => ['swim-pool-via-iq.fit', 2014, 1944];
        yield 'swim-via-iq.fit' => ['swim-via-iq.fit', 112, 77];
        yield 'time-jump.fit' => ['time-jump.fit', 717, 567];
        yield 'with-new-dynamics.fit' => ['with-new-dynamics.fit', 9925, 1317];
        yield 'with-power.fit' => ['with-power.fit', 5336, 4689];
    }

    public function testMissingDecoderIsReported(): void
    {
        $this->expectException(InstallationSpecificException::class);
        $this->expectExceptionMessageIsOrContains('The FIT decoder "/missing/fit-decoder" is not installed. See https://github.com/lowtower/Runalyze/wiki/Troubleshooting#an-import-fails-or-data-is-missing');

        $this->createConverter('/missing/fit-decoder')->convertFile($this->copyTestFile('Standard.fit'));
    }

    public function testEmptyPathUsesDefaultDecoder(): void
    {
        $path = $this->copyTestFile('Standard.fit');
        $converter = $this->createConverter('');

        if (! is_executable('/usr/local/bin/fit-decoder')) {
            $this->expectException(InstallationSpecificException::class);
            $this->expectExceptionMessageIsOrContains('The FIT decoder "/usr/local/bin/fit-decoder" is not installed.');

            $converter->convertFile($path);

            return;
        }

        $this->assertStringStartsWith("SUCCESS\n", new Filesystem()->readFile($converter->convertFile($path)));
    }

    #[TestWith(['<gpx></gpx>'])]
    #[TestWith([''])]
    #[TestWith(["\x0e\x10\x00"])]
    public function testInvalidFileIsRejected(string $contents): void
    {
        $path = $this->directory . '/activity.fit';
        file_put_contents($path, $contents);

        try {
            $this->createConverter($_SERVER['FIT_DECODER_PATH'])->convertFile($path);
            $this->fail('The file has been accepted.');
        } catch (ParserException) {
            $this->assertFileDoesNotExist($path . 'temp');
        }
    }

    public function testTruncatedFileKeepsCompleteRecords(): void
    {
        $path = $this->copyTestFile('Standard.fit');
        $contents = new Filesystem()->readFile($path);
        file_put_contents($path, substr($contents, 0, intdiv(strlen($contents), 2)));

        $output = $this->createConverter($_SERVER['FIT_DECODER_PATH'])->convertFile($path);
        $decoded = new Filesystem()->readFile($output);

        $this->assertStringStartsWith("SUCCESS\n", $decoded);
        $this->assertSame(445, substr_count($decoded, 'NAME=record NUMBER=20'));
    }

    public function testFileWithWrongChecksumKeepsRecords(): void
    {
        $path = $this->copyTestFile('Standard.fit');
        $contents = new Filesystem()->readFile($path);
        $lastByte = strlen($contents) - 1;
        $contents[$lastByte] = chr(ord($contents[$lastByte]) ^ 0xFF);
        file_put_contents($path, $contents);

        $output = $this->createConverter($_SERVER['FIT_DECODER_PATH'])->convertFile($path);

        $this->assertSame(872, substr_count(new Filesystem()->readFile($output), 'NAME=record NUMBER=20'));
    }

    private function copyTestFile(string $fileName): string
    {
        $path = $this->directory . '/' . $fileName;
        new Filesystem()->copy(self::PROJECT_DIRECTORY . '/tests/testfiles/fit/' . $fileName, $path);

        return $path;
    }

    private function createConverter(string $pathToFitDecoder): FitConverter
    {
        return new FitConverter($pathToFitDecoder);
    }
}
