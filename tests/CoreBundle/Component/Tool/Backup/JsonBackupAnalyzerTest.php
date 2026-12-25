<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Tool\Backup;

use PHPUnit\Framework\Attributes\TestWith;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\JsonBackupAnalyzer;
use Symfony\Component\Filesystem\Filesystem;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class JsonBackupAnalyzerTest extends \PHPUnit\Framework\TestCase
{
    public const string CURRENT_VERSION = '5.0.0';

    protected string $Base;

    protected function setUp(): void
    {
        $this->Base = __DIR__ . '/../../../../testfiles/backup/';
    }

    public function testVersionExtraction(): void
    {
        $versions = [
            '' => '',
            'no version' => '',
            '.0.1' => '',
            '0' => '',
            '1.0' => '1.0',
            '2.34' => '2.34',
            '2.5-dev' => '2.5',
            '2.6rc' => '2.6',
            '3.0.0-alpha' => '3.0',
            '3.0.1' => '3.0',
            '45.6-beta' => '45.6',
        ];

        foreach ($versions as $string => $version) {
            $this->assertEquals($version, JsonBackupAnalyzer::extractMajorAndMinorVersion((string) $string));
        }
    }

    public function testVersionExtractionForUnknownVersion(): void
    {
        $analyzer = new JsonBackupAnalyzer($this->Base . 'no-version.json.gz', self::CURRENT_VERSION);

        $this->assertFalse($analyzer->fileIsOkay());
        $this->assertFalse($analyzer->versionIsOkay());
        $this->assertSame('unknown', $analyzer->fileVersion());
    }

    public function testVersionExtractionForWrongVersion(): void
    {
        $analyzer = new JsonBackupAnalyzer($this->Base . 'wrong-version.json.gz', self::CURRENT_VERSION);

        $this->assertFalse($analyzer->fileIsOkay());
        $this->assertFalse($analyzer->versionIsOkay());
        $this->assertSame('v1.0-alpha', $analyzer->fileVersion());
    }

    public function testVersionExtractionForDefaultEmpty(): void
    {
        $analyzer = new JsonBackupAnalyzer($this->Base . 'default-empty.json.gz', self::CURRENT_VERSION);

        $this->assertTrue($analyzer->fileIsOkay());
        $this->assertTrue($analyzer->versionIsOkay());
        $this->assertSame([], $analyzer->errors());
        $this->assertSame(0, $analyzer->count('runalyze_training'));
        $this->assertSame(0, $analyzer->count('unknown_table'));
    }

    public function testVersionExtractionForDefaultInsert(): void
    {
        $analyzer = new JsonBackupAnalyzer($this->Base . 'default-insert.json.gz', self::CURRENT_VERSION);

        $this->assertTrue($analyzer->fileIsOkay());
        $this->assertTrue($analyzer->versionIsOkay());
    }

    public function testVersionExtractionForDefaultUpdate(): void
    {
        $analyzer = new JsonBackupAnalyzer($this->Base . 'default-update.json.gz', self::CURRENT_VERSION);

        $this->assertTrue($analyzer->fileIsOkay());
        $this->assertTrue($analyzer->versionIsOkay());
    }

    public function testCountsRowsInTheirTablesAndReportsUnexpectedTableNames(): void
    {
        $filesystem = new Filesystem();
        $filename = $filesystem->tempnam(sys_get_temp_dir(), 'backup-analyzer-');

        try {
            $archive = gzencode(implode("\n", [
                'version=' . self::CURRENT_VERSION,
                '{"99":{"name":"before any table"}}',
                '{"TABLE":"runalyze_sport"}',
                '{"1":{"name":"Running"}}',
                '{"2":{"name":"Swimming"}}',
                '',
                '{"TABLE":"runalyze_training"}',
                '{"3":{"distance":10}}',
                '',
                '{"TABLE":"unexpected_table"}',
                '',
            ]));
            $this->assertIsString($archive);
            $filesystem->dumpFile($filename, $archive);

            $analyzer = new JsonBackupAnalyzer($filename, self::CURRENT_VERSION);

            $this->assertTrue($analyzer->versionIsOkay());
            $this->assertFalse($analyzer->fileIsOkay());
            $this->assertSame(2, $analyzer->count('runalyze_sport'));
            $this->assertSame(1, $analyzer->count('runalyze_training'));
            $this->assertSame(0, $analyzer->count('unexpected_table'));
            $this->assertContains('Missing table: runalyze_account', $analyzer->errors());
            $this->assertContains('Additional table: unexpected_table', $analyzer->errors());
            $this->assertNotContains('Missing table: runalyze_sport', $analyzer->errors());
        } finally {
            $filesystem->remove($filename);
        }
    }

    public function testRejectsMalformedRowsAndDuplicateTableHeaders(): void
    {
        $compressed = file_get_contents($this->Base . 'default-empty.json.gz');
        $this->assertIsString($compressed);
        $contents = gzdecode($compressed);
        $this->assertIsString($contents);

        $filesystem = new Filesystem();
        $filename = $filesystem->tempnam(sys_get_temp_dir(), 'backup-analyzer-');

        try {
            foreach ([
                '{"1":{"name":"Truncated row"' => 'Invalid backup data row at line ',
                '{"1":null}' => 'Invalid backup data row at line ',
                '{"1":{"name":["Invalid"]}}' => 'Invalid backup data row at line ',
                '{"TABLE":"runalyze_sport"}' => 'Duplicate table: runalyze_sport',
            ] as $invalidLine => $expectedError) {
                $archive = gzencode(str_replace('{"TABLE":"runalyze_sport"}' . "\n", '{"TABLE":"runalyze_sport"}' . "\n" . $invalidLine . "\n", $contents));
                $this->assertIsString($archive);
                $filesystem->dumpFile($filename, $archive);

                $analyzer = new JsonBackupAnalyzer($filename, self::CURRENT_VERSION);

                $this->assertTrue($analyzer->versionIsOkay());
                $this->assertFalse($analyzer->fileIsOkay());
                $this->assertStringContainsString($expectedError, implode("\n", $analyzer->errors()));
            }
        } finally {
            $filesystem->remove($filename);
        }
    }

    #[TestWith(['{"TABLE":"unknown_%d"}'])]
    #[TestWith(['unexpected %d'])]
    public function testStopsReadingAfterTooManyProblems(string $line): void
    {
        $analyzer = $this->analyze('version=' . self::CURRENT_VERSION . "\n\n" . implode("\n\n", array_map(static fn (int $number): string => sprintf($line, $number), range(1, 1_000))));

        $this->assertTrue($analyzer->versionIsOkay());
        $this->assertFalse($analyzer->fileIsOkay());
        $this->assertStringContainsString('Too many problems', implode("\n", $analyzer->errors()));
        $this->assertLessThan(200, count($analyzer->errors()));
    }

    public function testRejectsTooLongLines(): void
    {
        $analyzer = $this->analyze('version=' . self::CURRENT_VERSION . "\n\n" . str_repeat(' ', 33 * 1024 * 1024));

        $this->assertFalse($analyzer->fileIsOkay());
        $this->assertContains('The uncompressed content of the file is too large.', $analyzer->errors());
    }

    public function testUnreadableVersionCanStillBeDisplayed(): void
    {
        $version = $this->analyze("version=\xff" . str_repeat('9', 1_000) . "\n")->fileVersion();

        $this->assertTrue(mb_check_encoding($version, 'UTF-8'));
        $this->assertLessThan(60, mb_strlen($version));
    }

    private function analyze(string $contents): JsonBackupAnalyzer
    {
        $filesystem = new Filesystem();
        $filename = $filesystem->tempnam(sys_get_temp_dir(), 'backup-analyzer-');

        try {
            $filesystem->dumpFile($filename, (string) gzencode($contents));

            return new JsonBackupAnalyzer($filename, self::CURRENT_VERSION);
        } finally {
            $filesystem->remove($filename);
        }
    }

    public function testVersionExtractionForWithEquipment(): void
    {
        $analyzer = new JsonBackupAnalyzer($this->Base . 'with-equipment.json.gz', self::CURRENT_VERSION);

        $this->assertTrue($analyzer->fileIsOkay());
        $this->assertTrue($analyzer->versionIsOkay());
    }
}
