<?php

declare(strict_types=1);

namespace App\Component\Installation;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Exception\IOExceptionInterface;
use Symfony\Component\Filesystem\Filesystem;

final readonly class InstallationFiles
{
    public function __construct(
        private Filesystem $filesystem,
        #[Autowire(param: 'kernel.project_dir')]
        private string $projectDirectory,
    ) {}

    public function canAddHtaccess(): bool
    {
        return is_writable($this->projectDirectory)
            && ! file_exists($this->projectDirectory . '/.htaccess')
            && is_file($this->projectDirectory . '/.htaccess.dist');
    }

    /**
     * @throws InstallationFailed if the rewrite file cannot be copied
     */
    public function installHtaccess(): void
    {
        $target = $this->projectDirectory . '/.htaccess';
        if (file_exists($target)) {
            return;
        }

        try {
            $this->filesystem->copy($target . '.dist', $target);
        } catch (IOExceptionInterface $exception) {
            throw new InstallationFailed('Could not copy .htaccess.dist to .htaccess.', previous: $exception);
        }
    }
}
