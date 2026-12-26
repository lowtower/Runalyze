<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Import\Converter;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Services\Import\Converter\AbstractShellBasedFileTypeConverter;
use Runalyze\Bundle\CoreBundle\Services\Import\Exception\UnsupportedFileException;

#[Group('import')]
final class ShellBasedFileTypeConverterTest extends TestCase
{
    public function testConversionIsStoppedAfterTheTimeout(): void
    {
        $converter = new class() extends AbstractShellBasedFileTypeConverter {
            public function getConvertibleFileExtension(): string
            {
                return 'slow';
            }

            public function getConvertedFileName(string $inputFile): string
            {
                return $inputFile . '.converted';
            }

            protected function buildCommand(string $inputFile, string $outputFile): string
            {
                return 'sleep 30 > ' . escapeshellarg($outputFile);
            }

            protected function timeoutInSeconds(): float
            {
                return 0.2;
            }

            protected function checkFirstLineOfOutput(string $firstLine): void {}
        };
        $path = sys_get_temp_dir() . '/' . bin2hex(random_bytes(8)) . '.slow';
        $start = microtime(true);

        try {
            $converter->convertFile($path);
            $this->fail('The timeout has been ignored.');
        } catch (UnsupportedFileException $exception) {
            $this->assertSame('The conversion of the file took too long.', $exception->getMessage());
        }

        $this->assertLessThan(10.0, microtime(true) - $start);
        $this->assertFileDoesNotExist($path . '.converted');
    }
}
