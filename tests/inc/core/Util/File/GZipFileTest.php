<?php

declare(strict_types=1);

namespace Runalyze\Tests\Util\File;

use LogicException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Util\File\GZipReader;
use Runalyze\Util\File\GZipWriter;
use RuntimeException;

#[Group('default')]
final class GZipFileTest extends TestCase
{
    private string $fileName;

    protected function setUp(): void
    {
        $this->fileName = (string) tempnam(sys_get_temp_dir(), 'gzip');
    }

    protected function tearDown(): void
    {
        unlink($this->fileName);
    }

    public function testWrittenLinesCanBeRead(): void
    {
        $writer = new GZipWriter($this->fileName);
        $writer->addToFile("first\n");
        $writer->addToFile("second\n");
        $writer->finish();

        $reader = new GZipReader($this->fileName);

        $this->assertSame("first\n", $reader->readLine());
        $this->assertFalse($reader->eof());
        $this->assertSame("second\n", $reader->readLine());
        $this->assertFalse($reader->readLine());
        $this->assertTrue($reader->eof());
    }

    public function testNothingIsWrittenAfterFinishing(): void
    {
        $writer = new GZipWriter($this->fileName);
        $writer->finish();
        $writer->addToFile('late');
        $writer->finish();

        $this->assertFalse(new GZipReader($this->fileName)->readLine());
    }

    public function testClosedFileCannotBeRead(): void
    {
        $reader = new GZipReader($this->fileName);
        $reader->close();
        $reader->close();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('The file has already been closed.');

        $reader->readLine();
    }

    public function testMissingFileCannotBeOpened(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('opened for reading');

        new GZipReader($this->fileName . '-missing');
    }
}
