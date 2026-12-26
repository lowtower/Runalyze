<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Import\Converter;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Services\Import\Converter\ExtractionLimit;
use Runalyze\Bundle\CoreBundle\Services\Import\Converter\KmzConverter;
use Runalyze\Bundle\CoreBundle\Services\Import\Converter\ZipConverter;
use Runalyze\Bundle\CoreBundle\Services\Import\Exception\UnsupportedFileException;
use Symfony\Component\Filesystem\Filesystem;
use ZipArchive;

#[Group('import')]
final class ZipConverterTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/zip-converter-' . bin2hex(random_bytes(8));
        new Filesystem()->mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    /**
     * @param array<string, string> $files
     */
    private function createArchive(string $name, array $files): string
    {
        $path = $this->directory . '/' . $name;
        $archive = new ZipArchive();
        $archive->open($path, ZipArchive::CREATE);
        foreach ($files as $fileName => $content) {
            $archive->addFromString($fileName, $content);
        }

        $archive->close();

        return $path;
    }

    public function testExtractsSupportedFilesWithinTheLimit(): void
    {
        $path = $this->createArchive('activities.zip', [
            'readme.txt' => 'ignored',
            'a.gpx' => 'first',
            'folder/b.gpx' => 'ignored',
            'c.gpx' => 'third',
        ]);

        $files = new ZipConverter(['gpx'], new ExtractionLimit(2, 10))->convertFile($path);

        $this->assertSame([$path . '.a.gpx', $path . '.c.gpx'], $files);
        $this->assertSame(['first', 'third'], array_map(file_get_contents(...), $files));
    }

    #[TestWith([1, 1000, 'The archive contains too many files.'])]
    #[TestWith([10, 15, 'The extracted archive is too large.'])]
    public function testRemovesAllExtractedFilesIfTheLimitIsExceeded(int $maxFiles, int $maxBytes, string $message): void
    {
        $path = $this->createArchive('activities.zip', [
            'a.gpx' => str_repeat('a', 10),
            'b.gpx' => str_repeat('b', 10),
        ]);

        try {
            new ZipConverter(['gpx'], new ExtractionLimit($maxFiles, $maxBytes))->convertFile($path);
            $this->fail('The limit has been ignored.');
        } catch (UnsupportedFileException $exception) {
            $this->assertSame($message, $exception->getMessage());
        }

        $this->assertSame([$path], glob($this->directory . '/*'));
    }

    public function testArchivesOfTheSameUploadShareTheLimitUntilItIsReset(): void
    {
        $limit = new ExtractionLimit(10, 15);
        $path = $this->createArchive('activities.zip', [
            'a.gpx' => str_repeat('a', 10),
        ]);
        $nestedPath = $this->createArchive('nested.kmz', [
            'doc.kml' => str_repeat('b', 10),
        ]);
        $kmzConverter = new KmzConverter($limit);

        new ZipConverter(['gpx'], $limit)->convertFile($path);
        try {
            $kmzConverter->convertFile($nestedPath);
            $this->fail('The limit has been ignored.');
        } catch (UnsupportedFileException $exception) {
            $this->assertSame('The extracted archive is too large.', $exception->getMessage());
        }

        $limit->reset();
        $this->assertSame([$nestedPath . '.doc.kml'], $kmzConverter->convertFile($nestedPath));
    }

    public function testFilesWithTooLongNamesAreSkipped(): void
    {
        $longName = str_repeat('a', 245) . '.gpx';
        $path = $this->createArchive('activities.zip', [
            $longName => 'cannot be stored',
            'b.gpx' => 'content',
        ]);

        new ZipConverter(['gpx'])->convertFile($path);

        $this->assertFileDoesNotExist($path . '.' . $longName);
        $this->assertStringEqualsFile($path . '.b.gpx', 'content');
    }

    public function testEncryptedFilesAreNotExtracted(): void
    {
        $path = $this->directory . '/encrypted.zip';
        $archive = new ZipArchive();
        $archive->open($path, ZipArchive::CREATE);
        $archive->setPassword('secret');
        $archive->addFromString('a.gpx', 'content');
        $archive->setEncryptionName('a.gpx', ZipArchive::EM_AES_256);
        $archive->close();

        $files = new ZipConverter(['gpx'])->convertFile($path);

        $this->assertSame([$path . '.a.gpx'], $files);
        $this->assertFileDoesNotExist($files[0]);
    }
}
