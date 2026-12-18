<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Kernel;

use App\Kernel;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Services\LegacyCache;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Filesystem\Filesystem;

#[Group('requiresKernel')]
final class ServiceConfigurationCacheTest extends TestCase
{
    public function testNonDebugKernelRebuildsTheContainerAfterServiceConfigurationChanges(): void
    {
        $projectDir = sys_get_temp_dir() . '/runalyze-service-cache-' . bin2hex(random_bytes(8));
        $filesystem = new Filesystem();
        $servicesFile = $projectDir . '/config/services.php';
        $configuration = <<<'PHP'
            <?php

            use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

            return static function (ContainerConfigurator $container): void {
                $container->parameters()->set('records.registered', false);
            };
            PHP;

        try {
            $filesystem->dumpFile($servicesFile, $configuration);
            $kernel = $this->createKernel($projectDir);
            $kernel->boot();
            $this->assertFalse($kernel->getContainer()->getParameter('records.registered'));
            $kernel->shutdown();

            $filesystem->dumpFile($servicesFile, str_replace('false', 'true', $configuration));
            $kernel = $this->createKernel($projectDir);
            $kernel->boot();
            $this->assertTrue($kernel->getContainer()->getParameter('records.registered'));
            $kernel->shutdown();
        } finally {
            $filesystem->remove($projectDir);
        }
    }

    public function testTestKernelsUseTheRunSpecificLegacyCacheDirectory(): void
    {
        $directory = getenv('RUNALYZE_TEST_LEGACY_CACHE_DIRECTORY');
        $this->assertIsString($directory);
        $this->assertDirectoryExists($directory);

        $probe = new LegacyCache(new FilesystemAdapter('legacy', 0, $directory));
        $keyword = bin2hex(random_bytes(16));
        $probe->set($keyword, 'cached-value', 3600);

        try {
            foreach (['test', 'test_empty'] as $environment) {
                $kernel = new Kernel($environment, true);
                $kernel->boot();

                try {
                    $container = $kernel->getContainer();
                    $this->assertSame($directory, $container->getParameter('app.legacy_cache_directory'));
                    $cache = $container->get('test.service_container')->get(LegacyCache::class);
                    $this->assertInstanceOf(LegacyCache::class, $cache);
                    $this->assertSame('cached-value', $cache->get($keyword));
                } finally {
                    $kernel->shutdown();
                }
            }
        } finally {
            $probe->delete($keyword);
        }
    }

    private function createKernel(string $projectDir): Kernel
    {
        return new class($projectDir) extends Kernel {
            public function __construct(
                private readonly string $testProjectDir
            ) {
                parent::__construct('prod', false);
            }

            public function getProjectDir(): string
            {
                return $this->testProjectDir;
            }

            public function registerBundles(): iterable
            {
                yield new FrameworkBundle();
            }
        };
    }
}
