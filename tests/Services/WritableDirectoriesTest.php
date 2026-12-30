<?php

declare(strict_types=1);

namespace App\Tests\Services;

use App\Services\WritableDirectories;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

#[Group('default')]
final class WritableDirectoriesTest extends TestCase
{
    private string $projectDirectory;

    protected function setUp(): void
    {
        $this->projectDirectory = sys_get_temp_dir() . '/writable-directories-' . bin2hex(random_bytes(8));
        foreach (WritableDirectories::REQUIRED as $directory) {
            new Filesystem()->mkdir($this->projectDirectory . '/' . $directory);
        }
    }

    protected function tearDown(): void
    {
        new Filesystem()->chmod($this->projectDirectory, 0777, recursive: true);
        new Filesystem()->remove($this->projectDirectory);
    }

    public function testBootstrapCreatesRequiredAndLegacyDirectoriesWithoutRewritingFiles(): void
    {
        new Filesystem()->remove($this->projectDirectory);
        $directories = new WritableDirectories($this->projectDirectory);
        $directories->createRuntimeDirectories();

        $this->assertSame([], $directories->findUnwritable());
        foreach (['data/views', 'var/email', 'var/sessions'] as $directory) {
            $this->assertDirectoryExists($this->projectDirectory . '/' . $directory);
        }
        $this->assertDirectoryDoesNotExist($this->projectDirectory . '/public/uploads');
        $this->assertDirectoryDoesNotExist($this->projectDirectory . '/var/lock');

        $file = $this->projectDirectory . '/data/sessions/marker';
        file_put_contents($file, 'keep');
        $directories->createRuntimeDirectories();
        $this->assertSame('keep', file_get_contents($file));
    }

    public function testDirectoriesCreatedOnDemandMayBeMissing(): void
    {
        $this->assertSame([], new WritableDirectories($this->projectDirectory)->findUnwritable());
    }

    public function testMissingRequiredDirectoryIsFound(): void
    {
        new Filesystem()->remove($this->projectDirectory . '/data/sessions');

        $this->assertSame(['data/sessions/'], new WritableDirectories($this->projectDirectory)->findUnwritable());
    }

    public function testExistingDirectoryWithoutWriteAccessIsFound(): void
    {
        if (posix_geteuid() === 0) {
            $this->markTestSkipped('The root user can write everywhere.');
        }

        new Filesystem()->mkdir($this->projectDirectory . '/var/lock', 0555);

        $this->assertSame(['var/lock/'], new WritableDirectories($this->projectDirectory)->findUnwritable());
    }
}
