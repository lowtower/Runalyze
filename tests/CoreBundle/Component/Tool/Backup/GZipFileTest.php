<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Tool\Backup;

use LogicException;
use OverflowException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\GZipReader;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\GZipWriter;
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

    public function testLinesLongerThanOneChunkAreReadCompletely(): void
    {
        $longLine = str_repeat('a', 200_000) . "\n";
        file_put_contents($this->fileName, gzencode($longLine . "\n" . 'end'));

        $reader = new GZipReader($this->fileName);

        $this->assertSame($longLine, $reader->readLine());
        $this->assertSame("\n", $reader->readLine());
        $this->assertSame('end', $reader->readLine());
        $this->assertFalse($reader->readLine());
    }

    public function testTooLongLineIsRejected(): void
    {
        file_put_contents($this->fileName, gzencode("short\n" . str_repeat('a', 101)));

        $reader = new GZipReader($this->fileName, maximumLineLength: 100);

        $this->assertSame("short\n", $reader->readLine());
        $this->expectException(OverflowException::class);

        $reader->readLine();
    }

    public function testHighlyCompressedContentIsRejected(): void
    {
        file_put_contents($this->fileName, gzencode(str_repeat(str_repeat('a', 999) . "\n", 1_000)));

        $reader = new GZipReader($this->fileName, alwaysAllowedSize: 1_000);
        $this->expectException(OverflowException::class);

        while ($reader->readLine() !== false);
    }

    public function testNormallyCompressedContentIsReadBeyondTheAlwaysAllowedSize(): void
    {
        $content = bin2hex(random_bytes(5_000));
        file_put_contents($this->fileName, gzencode($content));

        $this->assertSame($content, new GZipReader($this->fileName, alwaysAllowedSize: 1_000)->readLine());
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
