<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services;

use PHPUnit\Framework\Attributes\Group;
use Runalyze\Bundle\CoreBundle\Services\CompiledFilesClearer;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;

#[Group('requiresKernel')]
final class CompiledFilesClearerTest extends KernelTestCase
{
    private string $directory;

    private Filesystem $filesystem;

    protected function setUp(): void
    {
        $this->filesystem = new Filesystem();
        $this->directory = sys_get_temp_dir() . '/runalyze_compiled_files_' . uniqid();
    }

    protected function tearDown(): void
    {
        $this->filesystem->remove($this->directory);

        parent::tearDown();
    }

    public function testClearingTheCacheRemovesRoutesTemplatesAndTranslationsButKeepsTheContainer(): void
    {
        $compiled = ['twig/01/template.php', 'translations/catalogue.de.php', 'url_generating_routes.php', 'url_matching_routes.php', 'url_matching_routes.php.meta'];
        $kept = ['App_KernelProdContainer.php', 'ContainerAbc/getTwigService.php', 'pools/app/item'];

        foreach ([...$compiled, ...$kept] as $file) {
            $this->filesystem->dumpFile($this->directory . '/' . $file, '');
        }

        self::getContainer()->get('cache_clearer')
            ->clear($this->directory);

        foreach ($compiled as $file) {
            $this->assertFileDoesNotExist($this->directory . '/' . $file);
        }

        foreach ($kept as $file) {
            $this->assertFileExists($this->directory . '/' . $file);
        }
    }

    public function testMissingDirectoryIsIgnored(): void
    {
        $this->expectNotToPerformAssertions();

        new CompiledFilesClearer($this->filesystem)->clear($this->directory);
    }
}
