<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Services\AccountFiles;
use Symfony\Component\Filesystem\Filesystem;

#[Group('default')]
final class AccountFilesTest extends TestCase
{
    private string $dataDirectory;

    private Filesystem $filesystem;

    protected function setUp(): void
    {
        $this->dataDirectory = sys_get_temp_dir() . '/account-files-' . bin2hex(random_bytes(8));
        $this->filesystem = new Filesystem();
    }

    protected function tearDown(): void
    {
        $this->filesystem->remove($this->dataDirectory);
    }

    public function testOnlyFilesOfTheAccountAreRemoved(): void
    {
        $own = [
            'backup-tool/backup/12-runalyze-backup-20260101-1200-5-abcdef12.json.gz',
            'backup-tool/import/12-import-20260101-1200-abcdef12.json.gz',
            'poster/12-Running-2026-circular-4000-20260101-1200.png',
            'import/accounts/12/activity.fit',
        ];
        $foreign = [
            'backup-tool/backup/112-runalyze-backup-20260101-1200-5-abcdef12.json.gz',
            'backup-tool/backup/1-runalyze-backup-20260101-1200-12-abcdef12.json.gz',
            'backup-tool/import/123-import-20260101-1200-abcdef12.json.gz',
            'poster/1-Running-12-circular.png',
            'poster/.gitkeep',
            'import/accounts/1/activity.fit',
            'import/accounts/123/activity.fit',
        ];
        foreach ([...$own, ...$foreign] as $file) {
            $this->filesystem->dumpFile($this->dataDirectory . '/' . $file, '');
        }

        new AccountFiles($this->dataDirectory, $this->filesystem)->remove(12);

        foreach ($own as $file) {
            $this->assertFileDoesNotExist($this->dataDirectory . '/' . $file);
        }

        $this->assertDirectoryDoesNotExist($this->dataDirectory . '/import/accounts/12');
        foreach ($foreign as $file) {
            $this->assertFileExists($this->dataDirectory . '/' . $file);
        }
    }

    public function testMissingDirectoriesAreIgnored(): void
    {
        new AccountFiles($this->dataDirectory, $this->filesystem)->remove(12);

        $this->assertDirectoryDoesNotExist($this->dataDirectory);
    }
}
