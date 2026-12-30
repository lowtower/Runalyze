<?php

declare(strict_types=1);

namespace App\Tests\Component\Licensing;

use App\Component\Licensing\ComponentInventory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class ComponentInventoryTest extends TestCase
{
    private string $directory;

    private Filesystem $filesystem;

    protected function setUp(): void
    {
        $this->filesystem = new Filesystem();
        $this->directory = sys_get_temp_dir() . '/license-inventory-' . bin2hex(random_bytes(8));
        $this->filesystem->mkdir($this->directory . '/public/build');
    }

    protected function tearDown(): void
    {
        $this->filesystem->remove($this->directory);
    }

    public function testListsOnlyProductionPackagesAndDoesNotInventMissingLicenses(): void
    {
        $this->filesystem->dumpFile($this->directory . '/composer.lock', '{"packages":[{"name":"example/production","version":"v1","license":["MIT","BSD-3-Clause"]},{"name":"example/unknown","version":"v2"}],"packages-dev":[{"name":"example/dev","version":"v3","license":["MIT"]}]}');

        $this->assertSame([
            [
                'name' => 'example/production',
                'version' => 'v1',
                'license' => 'MIT / BSD-3-Clause',
            ],
            [
                'name' => 'example/unknown',
                'version' => 'v2',
                'license' => '',
            ],
        ], new ComponentInventory($this->filesystem, $this->directory)->phpPackages());
    }

    public function testCombinesBuildReportsWithoutDuplicatingVersions(): void
    {
        $inventory = new ComponentInventory($this->filesystem, $this->directory);
        $this->assertSame([], $inventory->frontendPackages());

        $this->filesystem->dumpFile($this->directory . '/public/build/third-party-licenses.json', '[{"name":"browser-code","version":"1","identifier":"MIT"}]');
        $this->filesystem->dumpFile($this->directory . '/public/build/third-party-notices.json', '[{"name":"browser-code","version":"1","identifier":"MIT"},{"name":"browser-code","version":"2","identifier":"MIT"},{"name":"font","version":"1","identifier":"OFL-1.1"},{"name":"unknown","version":"1"}]');

        $this->assertSame([
            [
                'name' => 'browser-code',
                'version' => '1',
                'license' => 'MIT',
            ],
            [
                'name' => 'browser-code',
                'version' => '2',
                'license' => 'MIT',
            ],
            [
                'name' => 'font',
                'version' => '1',
                'license' => 'OFL-1.1',
            ],
            [
                'name' => 'unknown',
                'version' => '1',
                'license' => '',
            ],
        ], $inventory->frontendPackages());
    }
}
