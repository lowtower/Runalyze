<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Tool\Backup;

use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\JsonBackupAnalyzer;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class JsonBackupAnalyzerTest extends \PHPUnit\Framework\TestCase
{
    public const string CURRENT_VERSION = '4.3.0';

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

    public function testVersionExtractionForWithEquipment(): void
    {
        $analyzer = new JsonBackupAnalyzer($this->Base . 'with-equipment.json.gz', self::CURRENT_VERSION);

        $this->assertTrue($analyzer->fileIsOkay());
        $this->assertTrue($analyzer->versionIsOkay());
    }
}
