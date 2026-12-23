<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services;

use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Symfony\Component\HttpKernel\CacheClearer\CacheClearerInterface;

/**
 * The container class depends on the service configuration (see Kernel::getContainerClass()). After a change of
 * that file, "cache:clear" itself builds the new container, considers the cache fresh and keeps all other files.
 */
final readonly class CompiledFilesClearer implements CacheClearerInterface
{
    public function __construct(
        private Filesystem $filesystem
    ) {}

    /**
     * @throws IOException if a file cannot be removed
     */
    public function clear(string $cacheDir): void
    {
        if (! is_dir($cacheDir)) {
            return;
        }

        $this->filesystem->remove(
            Finder::create()
                ->in($cacheDir)
                ->depth(0)
                ->name(['twig', 'translations', 'url_generating_routes.php*', 'url_matching_routes.php*'])
        );
    }
}
